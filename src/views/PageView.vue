<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-page nw-page-view">
		<FileViewer v-if="!isPage" :wiki-id="wikiId" :path="path" />
		<NcLoadingIcon v-else-if="loading && !detail" :size="32" />

		<NcEmptyContent v-else-if="notFound" :name="t('nextwiki', 'This page does not exist yet')" :description="path">
			<template #icon>
				<FileDocumentIcon />
			</template>
			<template #action>
				<NcButton variant="primary" @click="createMissing">
					{{ t('nextwiki', 'Create this page') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<NcNoteCard v-else-if="error" type="error" :text="error" />

		<template v-else-if="detail">
			<PageEditor
				v-if="mode === 'edit'"
				:wiki-id="wikiId"
				:detail="detail"
				@saved="onSaved"
				@published="onPublished"
				@close="setMode('read')" />

			<HistoryPanel
				v-else-if="mode === 'history'"
				:wiki-id="wikiId"
				:detail="detail"
				@changed="reload"
				@close="setMode('read')" />

			<template v-else>
				<header class="nw-page-header">
					<div class="nw-page-heading">
						<h1>{{ displayTitle }}</h1>
						<div class="nw-page-status">
							<span v-if="detail.deleted" class="nw-badge nw-badge-warning">{{ t('nextwiki', 'File deleted, still published') }}</span>
							<template v-if="detail.published">
								<span>{{ t('nextwiki', 'Published {when} by {who}', { when: relative(detail.published.revision.updatedAt), who: detail.page.publishedBy ?? '?' }) }}</span>
								<span v-if="detail.published.public" class="nw-badge">{{ t('nextwiki', 'Public') }}</span>
								<span v-if="detail.page.unpublishedChanges && !detail.deleted" class="nw-badge nw-badge-warning">{{ t('nextwiki', 'Unpublished changes') }}</span>
								<span v-if="detail.page.unpublishedChanges && !detail.deleted && detail.head?.source === 'sync'" class="nw-muted" :title="t('nextwiki', 'Saved outside the wiki editor, for example in Obsidian or the Files app')">{{ t('nextwiki', 'Last changed outside the wiki') }}</span>
							</template>
							<span v-else class="nw-badge nw-badge-warning">{{ t('nextwiki', 'Not published yet') }}</span>
							<span class="nw-muted">{{ detail.page.path }}</span>
						</div>
					</div>
					<div class="nw-page-actions">
						<NcButton v-if="canEdit && !detail.deleted" variant="primary" @click="setMode('edit')">
							<template #icon>
								<PencilIcon :size="20" />
							</template>
							{{ t('nextwiki', 'Edit') }}
						</NcButton>
						<NcButton v-if="canPublish" @click="publishOpen = true">
							<template #icon>
								<PublishIcon :size="20" />
							</template>
							{{ t('nextwiki', 'Publish') }}
						</NcButton>
						<NcButton @click="setMode('history')">
							<template #icon>
								<HistoryIcon :size="20" />
							</template>
							{{ t('nextwiki', 'History') }}
						</NcButton>
						<NcActions>
							<NcActionButton v-if="canEdit && detail.published" @click="unpublish">
								<template #icon>
									<EyeOffIcon :size="20" />
								</template>
								{{ t('nextwiki', 'Unpublish') }}
							</NcActionButton>
							<NcActionLink v-if="publicUrl" :href="publicUrl" target="_blank">
								<template #icon>
									<WebIcon :size="20" />
								</template>
								{{ t('nextwiki', 'Open public page') }}
							</NcActionLink>
							<NcActionLink :href="filesUrl">
								<template #icon>
									<FolderIcon :size="20" />
								</template>
								{{ t('nextwiki', 'Show in Files') }}
							</NcActionLink>
							<NcActionButton v-if="canEdit && !detail.deleted" @click="trashOpen = true">
								<template #icon>
									<DeleteIcon :size="20" />
								</template>
								{{ detail.trashbin === false ? t('nextwiki', 'Delete page') : t('nextwiki', 'Move to trash') }}
							</NcActionButton>
						</NcActions>
					</div>
				</header>

				<NcNoteCard v-if="canEdit && detail.conflicts?.length" type="warning" class="nw-conflict-banner">
					<p>
						{{ n('nextwiki', 'The desktop client saved a conflicting copy of this page {when}, because two people changed it at once.', 'The desktop client saved {count} conflicting copies of this page, the newest {when}, because two people changed it at once.', detail.conflicts.length, { count: detail.conflicts.length, when: relative(detail.conflicts[0].mtime) }) }}
					</p>
					<NcButton @click="conflictCopy = detail.conflicts[0]">
						{{ t('nextwiki', 'Compare and resolve') }}
					</NcButton>
				</NcNoteCard>
				<ConflictCopyDialog
					v-if="conflictCopy"
					:wiki-id="wikiId"
					:detail="detail"
					:copy="conflictCopy"
					:title="displayTitle"
					@close="conflictCopy = null"
					@resolved="onConflictResolved" />

				<div v-if="canEdit && detail.published && detail.working && detail.page.unpublishedChanges" class="nw-version-switch" role="tablist">
					<button :class="{ active: version === 'published' }" role="tab" @click="version = 'published'">
						{{ t('nextwiki', 'Published') }}
					</button>
					<button :class="{ active: version === 'working' }" role="tab" @click="version = 'working'">
						{{ t('nextwiki', 'Working copy') }}
					</button>
					<button :class="{ active: version === 'changes' }" role="tab" @click="version = 'changes'">
						{{ t('nextwiki', 'Changes') }}
					</button>
				</div>

				<article class="nw-page-content">
					<PluginPanel
						v-for="header in headers"
						:key="header.id + version"
						:panel="{ ...header, title: '' }"
						:page="shownPage"
						:helpers="helpers"
						class="nw-plugin-header" />
					<DiffView v-if="version === 'changes' && detail.published && detail.working" :before="detail.published.content" :after="detail.working.content" />
					<MarkdownView
						v-else
						:key="version"
						:markdown="shownMarkdown"
						:context="renderContext"
						:base-rows="baseRows"
						:load-base="loadBase"
						:load-data="dataRecords"
						:page="pluginPage"
						:helpers="helpers"
						@rendered="onRendered" />
				</article>
			</template>
		</template>

		<PublishDialog
			v-if="publishOpen && detail"
			:wiki-id="wikiId"
			:path="detail.page.path"
			@close="publishOpen = false"
			@published="onPublished" />

		<TrashPageDialog
			v-if="trashOpen && detail"
			:wiki-id="wikiId"
			:path="detail.page.path"
			:title="detail.page.title"
			:published="!!detail.published"
			:trashbin="detail.trashbin !== false"
			@close="trashOpen = false"
			@trashed="onTrashed" />
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, defineAsyncComponent, onBeforeUnmount, ref, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import EyeOffIcon from 'vue-material-design-icons/EyeOff.vue'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import HistoryIcon from 'vue-material-design-icons/History.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import PublishIcon from 'vue-material-design-icons/Publish.vue'
import WebIcon from 'vue-material-design-icons/Web.vue'
import { ApiError, api, type PageDetail, type PageInfo } from '../api.ts'
import DiffView from '../components/DiffView.vue'
import FileViewer from '../components/FileViewer.vue'
import MarkdownView from '../components/MarkdownView.vue'
import PluginPanel from '../components/PluginPanel.vue'
import PublishDialog from '../components/PublishDialog.vue'
import TrashPageDialog from '../components/TrashPageDialog.vue'
import { makeHelpers, onPluginsChanged, pageHeaders, panels, setCurrentPage } from '../plugins.ts'
import { settleSidebar, sidebarView } from '../sidebar.ts'
import { appContext } from '../context.ts'
import type { Heading } from '../render/index.ts'
import { backlinks, baseRows, canEdit, dataRecords, forgetData, openWiki, pluginPages, refreshPages, state, updatePage } from '../store.ts'
import { relative } from '../time.ts'
import ConflictCopyDialog from '../components/ConflictCopyDialog.vue'
import type { ConflictCopy } from '../api.ts'

const PageEditor = defineAsyncComponent(() => import('../components/PageEditor.vue'))
const HistoryPanel = defineAsyncComponent(() => import('../components/HistoryPanel.vue'))

const props = defineProps<{ wikiId: number, path: string }>()
const route = useRoute()
const router = useRouter()

const detail = ref<PageDetail | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)
const notFound = ref(false)
const version = ref<'published' | 'working' | 'changes'>('published')
const publishOpen = ref(false)
const trashOpen = ref(false)
const properties = ref<Record<string, unknown>>({})
const headings = ref<Heading[]>([])

const mode = computed(() => (route.query.edit ? 'edit' : route.query.history ? 'history' : 'read'))

function setMode(next: 'read' | 'edit' | 'history') {
	const query = { ...route.query }
	delete query.edit
	delete query.history
	if (next !== 'read') {
		query[next] = '1'
	}
	router.replace({ query })
}

const isPage = computed(() => /\.md$/i.test(props.path))

async function reload() {
	if (!isPage.value) {
		await openWiki(props.wikiId)
		return
	}
	loading.value = true
	error.value = null
	notFound.value = false
	try {
		await openWiki(props.wikiId)
		detail.value = await api.getPage(props.wikiId, props.path)
		updatePage(detail.value.page)
		if (showWorkingAfterWrite) {
			// A plugin just changed the working copy: show that version.
			showWorkingAfterWrite = false
			version.value = 'working'
		} else {
			version.value = detail.value.published || !canEdit.value ? 'published' : 'working'
		}
	} catch (e) {
		detail.value = null
		if (e instanceof ApiError && e.status === 404) {
			notFound.value = true
		} else {
			error.value = e instanceof Error ? e.message : String(e)
		}
	} finally {
		loading.value = false
	}
}

watch(() => [props.wikiId, props.path], reload, { immediate: true })

const shownMarkdown = computed(() => {
	if (!detail.value) {
		return ''
	}
	if (version.value === 'published' && detail.value.published) {
		return detail.value.published.content
	}
	return detail.value.working?.content ?? detail.value.published?.content ?? ''
})

const renderContext = computed(() => appContext(props.wikiId, props.path, version.value === 'published' ? 'published' : 'working'))

const displayTitle = computed(() => {
	const page = detail.value?.page
	if (!page) {
		return ''
	}
	return version.value === 'published' && page.publishedTitle ? page.publishedTitle : page.title
})

const canPublish = computed(() => canEdit.value && !!detail.value && (detail.value.page.pendingChange !== null || detail.value.deleted))

let showWorkingAfterWrite = false

/** What plugins know about the page on screen. */
const pluginPage = computed(() => ({
	wikiId: props.wikiId,
	path: props.path,
	mode: version.value === 'published' ? 'published' as const : 'working' as const,
	// Editors write to the working copy. On the published view that is only
	// safe while both versions are the same, which is the usual case.
	canWrite: canEdit.value && (version.value === 'working' || !detail.value?.page.unpublishedChanges),
}))

const helpers = computed(() => makeHelpers(props.wikiId, pluginPage.value.canWrite, {
	pages: pluginPages,
	loadNote: (path) => api.content(props.wikiId, path, version.value === 'published' ? 'published' : 'working').catch(() => null),
	notify: (message, type) => (type === 'error' ? showError(message) : showSuccess(message)),
	refresh: () => {
		forgetData()
		reload()
	},
	onDataWritten: () => forgetData(),
	onWritten: () => {
		forgetData()
		showWorkingAfterWrite = true
		reload()
	},
	renderContext: () => renderContext.value,
}))

const pluginVersion = ref(0)
const stopPlugins = onPluginsChanged(() => pluginVersion.value++)
onBeforeUnmount(stopPlugins)
const shownPage = computed(() => ({ ...pluginPage.value, frontmatter: properties.value }))
const sidePanels = computed(() => (pluginVersion.value >= 0 ? panels(shownPage.value) : []))
const headers = computed(() => (pluginVersion.value >= 0 ? pageHeaders(shownPage.value) : []))
watchEffect(() => setCurrentPage({ ...shownPage.value, helpers: helpers.value }))
onBeforeUnmount(() => setCurrentPage(null))
const links = computed<PageInfo[]>(() => (state.current ? backlinks(props.path) : []))
// The editor fills the sidebar itself; history shows none.
watchEffect(() => {
	if (mode.value === 'edit') {
		return
	}
	sidebarView.value = detail.value && mode.value === 'read'
		? {
				title: displayTitle.value,
				subtitle: detail.value.page.path,
				page: shownPage.value,
				helpers: helpers.value,
				panels: sidePanels.value,
				properties: properties.value,
				headings: headings.value,
				links: links.value,
			}
		: null
})
onBeforeUnmount(() => {
	sidebarView.value = null
})

const publicUrl = computed(() => {
	const wiki = state.current?.wiki
	if (!wiki?.publicEnabled || !wiki.publicSlug || !detail.value?.published?.public) {
		return null
	}
	return generateUrl(`/apps/nextwiki/s/${wiki.publicSlug}/${props.path.split('/').map(encodeURIComponent).join('/')}`)
})

const filesUrl = computed(() => {
	const root = state.current?.rootPath ?? ''
	const full = `/${root}/${props.path}`.replace(/\/+/g, '/')
	const dir = full.slice(0, full.lastIndexOf('/')) || '/'
	return generateUrl(`/apps/files/?dir=${encodeURIComponent(dir)}&openfile=true&scrollto=${encodeURIComponent(full.slice(full.lastIndexOf('/') + 1))}`)
})

function onRendered(result: { frontmatter: Record<string, unknown>, headings: Heading[] }) {
	properties.value = result.frontmatter
	headings.value = result.headings
	// Once per page: open the sidebar if a panel asks to, for this page's properties.
	settleSidebar(`${props.wikiId}:${props.path}`, sidePanels.value, shownPage.value)
}

function loadBase(path: string) {
	return api.fileText(props.wikiId, path)
}

const conflictCopy = ref<ConflictCopy | null>(null)

async function onConflictResolved() {
	conflictCopy.value = null
	forgetData()
	await reload()
}

async function onSaved() {
	await reload()
}

async function onPublished() {
	publishOpen.value = false
	await reload()
	await refreshPages()
	setMode('read')
}

/**
 * A published page stays on screen, marked as deleted, with Publish to take it
 * down for readers. An unpublished page is gone, so go to the wiki's home.
 */
async function onTrashed(published: boolean) {
	trashOpen.value = false
	await refreshPages()
	if (published) {
		setMode('read')
		await reload()
	} else {
		router.push({ name: 'wiki', params: { wikiId: props.wikiId } })
	}
}

async function unpublish() {
	if (!detail.value) {
		return
	}
	try {
		await api.unpublish(props.wikiId, detail.value.page.path)
		showSuccess(t('nextwiki', 'The page is no longer published'))
		await reload()
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	}
}

async function createMissing() {
	try {
		const name = props.path.replace(/^.*\//, '').replace(/\.md$/i, '')
		const page = await api.createPage(props.wikiId, props.path, `# ${name}\n\n`)
		updatePage(page)
		await refreshPages()
		router.replace({ name: 'page', params: { wikiId: props.wikiId, path: page.path }, query: { edit: '1' } })
		await reload()
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	}
}
</script>
