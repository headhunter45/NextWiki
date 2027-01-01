<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-page nw-changes">
		<h2>{{ t('nextwiki', 'Changes to publish') }}</h2>
		<p class="nw-muted">
			{{ t('nextwiki', 'Readers see none of these until they are published: edits, new pages, moved pages and deleted pages.') }}
		</p>
		<NcLoadingIcon v-if="loading" :size="32" />
		<NcNoteCard v-else-if="error" type="error" :text="error" />
		<template v-else>
			<!-- A large publish runs on the server; its pages leave the list until it is done. -->
			<div v-if="publishing" class="nw-changes-progress" role="status">
				<p>
					<strong>{{ n('nextwiki', 'Publishing {done} of {total} change…', 'Publishing {done} of {total} changes…', publishing.total, { done: publishing.done, total: publishing.total }) }}</strong>
				</p>
				<NcProgressBar :value="publishing.total ? Math.round(publishing.done * 100 / publishing.total) : 0" size="medium" />
				<p class="nw-muted">
					{{ t('nextwiki', 'You can leave this page: publishing carries on in the background, and this list updates when you come back.') }}
				</p>
			</div>
			<NcEmptyContent v-if="!listItems.length && !publishing" :name="t('nextwiki', 'Nothing to publish')" :description="t('nextwiki', 'Every page is published as it is now.')" />
			<template v-else-if="listItems.length">
				<div class="nw-changes-toolbar">
					<label class="nw-change-check">
						<input ref="allBox" type="checkbox" :checked="allSelected" @change="toggleAll(($event.target as HTMLInputElement).checked)">
						{{ n('nextwiki', '{count} change selected', '{count} changes selected', selectedCount, { count: selectedCount }) }}
					</label>
					<span class="nw-muted">{{ t('nextwiki', 'Shift-click to select a range.') }}</span>
					<span class="nw-changes-views">
						<template v-if="view === 'tree'">
							<NcButton variant="tertiary" @click="expandAll">{{ t('nextwiki', 'Expand all') }}</NcButton>
							<NcButton variant="tertiary" @click="expanded = new Set()">{{ t('nextwiki', 'Collapse all') }}</NcButton>
						</template>
						<NcButton :variant="view === 'list' ? 'secondary' : 'tertiary'" :pressed="view === 'list'" :aria-label="t('nextwiki', 'Show as a list')" :title="t('nextwiki', 'Show as a list')" @click="setView('list')">
							<template #icon><FormatListBulletedIcon :size="20" /></template>
						</NcButton>
						<NcButton :variant="view === 'tree' ? 'secondary' : 'tertiary'" :pressed="view === 'tree'" :aria-label="t('nextwiki', 'Show as folders')" :title="t('nextwiki', 'Show as folders')" @click="setView('tree')">
							<template #icon><FileTreeIcon :size="20" /></template>
						</NcButton>
					</span>
				</div>
				<!-- Only the lines in view are drawn, so the list stays quick with thousands of changes. -->
				<div ref="scroller" class="nw-changes-list" :style="{ height: listHeight }" @scroll="onScroll">
					<div class="nw-changes-spacer" :style="{ height: `${lines.length * LINE_HEIGHT}px` }">
						<div class="nw-changes-window" :style="{ transform: `translateY(${range.start * LINE_HEIGHT}px)` }">
							<template v-for="(line, i) in shownLines" :key="line.key">
								<h3 v-if="line.type === 'group'" class="nw-changes-heading">
									{{ line.label }} <span class="nw-muted">({{ line.count }})</span>
								</h3>
								<ChangeFolderRow
									v-else-if="line.type === 'folder'"
									:folder="line.folder"
									:depth="line.depth"
									:expanded="line.expanded"
									:state="selectionState(line.folder.ids, selected)"
									@expand="toggleFolder(line.folder.path)"
									@select="selectIds(line.folder.ids, $event)" />
								<ChangeRow
									v-else
									:item="line.item"
									:checked="selected.has(line.item.page.id)"
									:wiki-id="wikiId"
									:depth="line.depth"
									:kind="line.depth === undefined ? undefined : kinds[line.item.change]"
									@toggle="toggle(range.start + i, $event)" />
							</template>
						</div>
					</div>
				</div>
				<PublishBar ref="bar" :count="selectedCount" :busy="busy" @publish="publish" />
			</template>
		</template>
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcProgressBar from '@nextcloud/vue/components/NcProgressBar'
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch, watchEffect } from 'vue'
import { api, type PendingChange, type PublishJob } from '../api.ts'
import FileTreeIcon from 'vue-material-design-icons/FileTree.vue'
import FormatListBulletedIcon from 'vue-material-design-icons/FormatListBulleted.vue'
import { type ChangeItem, changeLines, changeTree, folderPaths, idsBetween, selectionState, treeLines, visibleRange } from '../changes.ts'
import ChangeFolderRow from '../components/ChangeFolderRow.vue'
import ChangeRow from '../components/ChangeRow.vue'
import PublishBar from '../components/PublishBar.vue'
import { openWiki, refreshPages } from '../store.ts'

const props = defineProps<{ wikiId: number }>()

/** Height of every line in the list, in pixels; must match the CSS. */
const LINE_HEIGHT = 40

const items = shallowRef<ChangeItem[]>([])
// Replaced on every change rather than changed in place, so only the drawn
// rows and the counts react, not every row of a long list.
const selected = shallowRef(new Set<number>())
/** Large publishes still running on the server. */
const jobs = shallowRef<PublishJob[]>([])
const busyIds = computed(() => new Set(jobs.value.flatMap((job) => job.pageIds)))
/** The changes to show: pages in a running publish are left out until it is done. */
const listItems = computed(() => (busyIds.value.size ? items.value.filter((i) => !busyIds.value.has(i.page.id)) : items.value))
/** Progress of the running publishes, added together. */
const publishing = computed(() => {
	const active = jobs.value.filter((job) => job.state === 'queued' || job.state === 'running')
	if (!active.length) {
		return null
	}
	return {
		total: active.reduce((sum, job) => sum + job.total, 0),
		done: active.reduce((sum, job) => sum + job.done, 0),
	}
})
const loading = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const bar = ref<InstanceType<typeof PublishBar> | null>(null)
const allBox = ref<HTMLInputElement | null>(null)

const labels: Record<PendingChange, string> = {
	edited: t('nextwiki', 'Edited'),
	new: t('nextwiki', 'Never published'),
	moved: t('nextwiki', 'Moved or renamed'),
	deleted: t('nextwiki', 'Deleted (still published)'),
}

/** Short names for the kind of change, shown beside each page in the tree. */
const kinds: Record<PendingChange, string> = {
	edited: t('nextwiki', 'Edited'),
	new: t('nextwiki', 'New'),
	moved: t('nextwiki', 'Moved'),
	deleted: t('nextwiki', 'Deleted'),
}

const VIEW_KEY = 'nextwiki.changesView'
const view = ref<'list' | 'tree'>(localStorage.getItem(VIEW_KEY) === 'tree' ? 'tree' : 'list')
function setView(value: 'list' | 'tree') {
	view.value = value
	localStorage.setItem(VIEW_KEY, value)
	lastLine = null
}

const tree = computed(() => changeTree(listItems.value))
// Folders start collapsed, so only the top level is drawn until one is opened.
const expanded = shallowRef(new Set<string>())
function toggleFolder(path: string) {
	const next = new Set(expanded.value)
	if (!next.delete(path)) {
		next.add(path)
	}
	expanded.value = next
	lastLine = null
}
function expandAll() {
	expanded.value = new Set(folderPaths(tree.value))
	lastLine = null
}

const lines = computed(() => (view.value === 'tree' ? treeLines(tree.value, expanded.value) : changeLines(listItems.value, labels)))
const selectedCount = computed(() => selected.value.size)
const allSelected = computed(() => listItems.value.length > 0 && selected.value.size === listItems.value.length)
watchEffect(() => {
	if (allBox.value) {
		allBox.value.indeterminate = selected.value.size > 0 && !allSelected.value
	}
})

const scroller = ref<HTMLElement | null>(null)
const scrollTop = ref(0)
const viewport = ref(600)
const range = computed(() => visibleRange(scrollTop.value, viewport.value, LINE_HEIGHT, lines.value.length))
const shownLines = computed(() => lines.value.slice(range.value.start, range.value.end))
// As tall as its lines, up to most of the window; the border adds 2px.
const listHeight = computed(() => `min(${lines.value.length * LINE_HEIGHT + 2}px, max(240px, calc(100vh - 320px)))`)

let frame = 0
function onScroll() {
	if (frame) {
		return
	}
	frame = requestAnimationFrame(() => {
		frame = 0
		scrollTop.value = scroller.value?.scrollTop ?? 0
	})
}

const resize = new ResizeObserver(() => {
	viewport.value = scroller.value?.clientHeight ?? viewport.value
})
watch(scroller, (el, old) => {
	if (old) {
		resize.unobserve(old)
	}
	if (el) {
		resize.observe(el)
		viewport.value = el.clientHeight
		scrollTop.value = el.scrollTop
	}
})
onBeforeUnmount(() => {
	resize.disconnect()
	if (frame) {
		cancelAnimationFrame(frame)
	}
})

let lastLine: number | null = null

/** Ticks or clears one change; with Shift, every change since the last one ticked or cleared. */
function toggle(lineIndex: number, asRange: boolean) {
	const line = lines.value[lineIndex]
	if (line?.type !== 'item') {
		return
	}
	const id = line.item.page.id
	const on = !selected.value.has(id)
	const ids = asRange && lastLine !== null ? idsBetween(lines.value, lastLine, lineIndex) : [id]
	const next = new Set(selected.value)
	for (const each of ids) {
		if (on) {
			next.add(each)
		} else {
			next.delete(each)
		}
	}
	selected.value = next
	lastLine = lineIndex
}

/** Ticks or clears every change in a folder, at any depth. */
function selectIds(ids: number[], value: boolean) {
	const next = new Set(selected.value)
	for (const id of ids) {
		if (value) {
			next.add(id)
		} else {
			next.delete(id)
		}
	}
	selected.value = next
	lastLine = null
}

function toggleAll(value: boolean) {
	selected.value = value ? new Set(listItems.value.map((i) => i.page.id)) : new Set()
	lastLine = null
}

async function load() {
	loading.value = true
	error.value = null
	try {
		await openWiki(props.wikiId)
		const pending = await api.pending(props.wikiId)
		items.value = pending.items
		jobs.value = pending.jobs
		// Edits, moves and deletions are selected by default; never-published pages are a choice.
		selected.value = new Set(listItems.value.filter((i) => i.change !== 'new').map((i) => i.page.id))
		lastLine = null
		follow()
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		loading.value = false
	}
}

async function publish(message: string) {
	busy.value = true
	try {
		const ids = [...selected.value]
		const result = await api.publishMany(props.wikiId, ids, message.trim() || undefined)
		bar.value?.clear()
		if ('job' in result) {
			// A large batch: the server publishes it in chunks, and this page shows how far it is.
			jobs.value = [...jobs.value, result.job]
			selected.value = new Set()
			lastLine = null
			follow()
			return
		}
		showPublished(result.published, result.skipped ?? 0)
		// Drop the published rows here instead of loading thousands again.
		const done = new Set(result.pageIds)
		items.value = items.value.filter((i) => !done.has(i.page.id))
		selected.value = new Set()
		lastLine = null
		await nextTick()
		await refreshPages()
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
		// Some pages may have been published before the error, so load the list again.
		busy.value = false
		await load()
	} finally {
		busy.value = false
	}
}

/** Says how many were published, and warns about any that weren't. */
function showPublished(published: number, skipped: number) {
	if (published > 0 || skipped === 0) {
		showSuccess(n('nextwiki', 'Published {count} change', 'Published {count} changes', published, { count: published }))
	}
	if (skipped > 0) {
		showWarning(n('nextwiki', '{count} change could not be published and is still in the list. The server log says why.', '{count} changes could not be published and are still in the list. The server log says why.', skipped, { count: skipped }))
	}
}

let following = false
let stopped = false
onBeforeUnmount(() => {
	stopped = true
})

/**
 * Moves running publishes along while this page is open, a chunk at a time,
 * and shows the result like a small publish once they finish. The server
 * also finishes them in the background when nobody is here.
 */
async function follow() {
	if (following) {
		return
	}
	following = true
	let unreachable = false
	try {
		while (!stopped) {
			const active = jobs.value.filter((job) => job.state === 'queued' || job.state === 'running')
			if (!active.length) {
				break
			}
			let moved = false
			for (const job of active) {
				let next: PublishJob
				try {
					next = await api.stepPublishJob(props.wikiId, job.id)
				} catch (e) {
					// The server couldn't be asked; stop following rather than retry in a loop.
					unreachable = true
					showError(t('nextwiki', 'Could not check on publishing: {error}. It carries on in the server; open this page again to see how far it is.', { error: e instanceof Error ? e.message : String(e) }))
					break
				}
				moved = moved || next.done !== job.done || next.state !== job.state
				jobs.value = jobs.value.map((j) => (j.id === next.id ? next : j))
				if (next.state === 'done') {
					showPublished(next.published, next.skipped ?? 0)
				} else if (next.state === 'failed') {
					showError(t('nextwiki', 'Publishing stopped after {done} of {total} changes: {error}', { done: next.done, total: next.total, error: next.error ?? '' }))
				}
			}
			if (unreachable) {
				break
			}
			if (!moved) {
				// The background job is working on it; look again shortly.
				await new Promise((resolve) => setTimeout(resolve, 3000))
			}
		}
	} finally {
		following = false
	}
	if (unreachable) {
		return
	}
	if (!stopped && jobs.value.length) {
		// Finished or stopped: show the list as it now stands, as after a small publish.
		jobs.value = []
		await load()
		await refreshPages()
	}
}

watch(() => props.wikiId, load, { immediate: true })
</script>
