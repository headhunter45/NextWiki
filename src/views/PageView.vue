<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-page nw-page-view">
		<NcLoadingIcon v-if="loading && !detail" :size="32" />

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
							</template>
							<span v-else class="nw-badge nw-badge-warning">{{ t('nextwiki', 'Not published yet') }}</span>
							<span class="nw-muted">{{ detail.page.path }}</span>
						</div>
					</div>
					<div class="nw-page-actions">
						<NcButton v-if="!detail.deleted" variant="primary" @click="setMode('edit')">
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
							<NcActionButton v-if="detail.published" @click="unpublish">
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
						</NcActions>
					</div>
				</header>

				<div v-if="detail.published && detail.working && detail.page.unpublishedChanges" class="nw-version-switch" role="tablist">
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

				<div class="nw-page-body">
					<article class="nw-page-content">
						<DiffView v-if="version === 'changes' && detail.published && detail.working" :before="detail.published.content" :after="detail.working.content" />
						<MarkdownView
							v-else
							:key="version"
							:markdown="shownMarkdown"
							:context="renderContext"
							:base-rows="baseRows"
							:load-base="loadBase"
							@rendered="onRendered" />
					</article>
					<aside class="nw-page-aside">
						<PropertiesPanel v-if="Object.keys(properties).length" :properties="properties" />
						<nav v-if="headings.length > 1" class="nw-toc">
							<h3>{{ t('nextwiki', 'On this page') }}</h3>
							<ul>
								<li v-for="h in headings" :key="h.id" :style="{ paddingInlineStart: `${(h.depth - minDepth) * 12}px` }">
									<a :href="`#${h.id}`">{{ h.text }}</a>
								</li>
							</ul>
						</nav>
						<div v-if="links.length" class="nw-backlinks">
							<h3>{{ t('nextwiki', 'Linked from') }}</h3>
							<ul>
								<li v-for="page in links" :key="page.id">
									<RouterLink :to="{ name: 'page', params: { wikiId, path: page.path } }">
										{{ page.title }}
									</RouterLink>
								</li>
							</ul>
						</div>
					</aside>
				</div>
			</template>
		</template>

		<PublishDialog
			v-if="publishOpen && detail"
			:wiki-id="wikiId"
			:path="detail.page.path"
			@close="publishOpen = false"
			@published="onPublished" />
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, defineAsyncComponent, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import EyeOffIcon from 'vue-material-design-icons/EyeOff.vue'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import HistoryIcon from 'vue-material-design-icons/History.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import PublishIcon from 'vue-material-design-icons/Publish.vue'
import WebIcon from 'vue-material-design-icons/Web.vue'
import { ApiError, api, type PageDetail, type PageInfo } from '../api.ts'
import DiffView from '../components/DiffView.vue'
import MarkdownView from '../components/MarkdownView.vue'
import PropertiesPanel from '../components/PropertiesPanel.vue'
import PublishDialog from '../components/PublishDialog.vue'
import { appContext } from '../context.ts'
import type { Heading } from '../render/index.ts'
import { backlinks, baseRows, openWiki, refreshPages, state, updatePage } from '../store.ts'
import { relative } from '../time.ts'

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

async function reload() {
	loading.value = true
	error.value = null
	notFound.value = false
	try {
		await openWiki(props.wikiId)
		detail.value = await api.getPage(props.wikiId, props.path)
		updatePage(detail.value.page)
		version.value = detail.value.published ? 'published' : 'working'
		if (!detail.value.published) {
			version.value = 'working'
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

const canPublish = computed(() => !!detail.value && !detail.value.deleted && (!detail.value.published || detail.value.page.unpublishedChanges))
const links = computed<PageInfo[]>(() => (state.current ? backlinks(props.path) : []))
const minDepth = computed(() => Math.min(...headings.value.map((h) => h.depth)))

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
}

function loadBase(path: string) {
	return api.fileText(props.wikiId, path)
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
