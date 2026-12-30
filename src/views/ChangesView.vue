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
		<NcEmptyContent v-else-if="!items.length" :name="t('nextwiki', 'Nothing to publish')" :description="t('nextwiki', 'Every page is published as it is now.')" />
		<template v-else>
			<div class="nw-changes-toolbar">
				<label class="nw-change-check">
					<input ref="allBox" type="checkbox" :checked="allSelected" @change="toggleAll(($event.target as HTMLInputElement).checked)">
					{{ n('nextwiki', '{count} change selected', '{count} changes selected', selectedCount, { count: selectedCount }) }}
				</label>
				<span class="nw-muted">{{ t('nextwiki', 'Shift-click to select a range.') }}</span>
			</div>
			<!-- Only the lines in view are drawn, so the list stays quick with thousands of changes. -->
			<div ref="scroller" class="nw-changes-list" :style="{ height: listHeight }" @scroll="onScroll">
				<div class="nw-changes-spacer" :style="{ height: `${lines.length * LINE_HEIGHT}px` }">
					<div class="nw-changes-window" :style="{ transform: `translateY(${range.start * LINE_HEIGHT}px)` }">
						<template v-for="(line, i) in shownLines" :key="line.key">
							<h3 v-if="line.type === 'group'" class="nw-changes-heading">
								{{ line.label }} <span class="nw-muted">({{ line.count }})</span>
							</h3>
							<ChangeRow
								v-else
								:item="line.item"
								:checked="selected.has(line.item.page.id)"
								:wiki-id="wikiId"
								@toggle="toggle(range.start + i, $event)" />
						</template>
					</div>
				</div>
			</div>
			<PublishBar ref="bar" :count="selectedCount" :busy="busy" @publish="publish" />
		</template>
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch, watchEffect } from 'vue'
import { api, type PendingChange } from '../api.ts'
import { type ChangeItem, changeLines, idsBetween, visibleRange } from '../changes.ts'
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

const lines = computed(() => changeLines(items.value, labels))
const selectedCount = computed(() => selected.value.size)
const allSelected = computed(() => items.value.length > 0 && selected.value.size === items.value.length)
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

function toggleAll(value: boolean) {
	selected.value = value ? new Set(items.value.map((i) => i.page.id)) : new Set()
	lastLine = null
}

async function load() {
	loading.value = true
	error.value = null
	try {
		await openWiki(props.wikiId)
		items.value = await api.pending(props.wikiId)
		// Edits, moves and deletions are selected by default; never-published pages are a choice.
		selected.value = new Set(items.value.filter((i) => i.change !== 'new').map((i) => i.page.id))
		lastLine = null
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
		showSuccess(n('nextwiki', 'Published {count} change', 'Published {count} changes', result.published, { count: result.published }))
		bar.value?.clear()
		// Drop the published rows here instead of loading thousands again.
		const done = new Set(ids)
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

watch(() => props.wikiId, load, { immediate: true })
</script>
