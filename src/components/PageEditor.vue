<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-editor" :class="{ 'is-narrow': narrow }">
		<div class="nw-editor-toolbar">
			<h2>{{ t('nextwiki', 'Editing {title}', { title: detail.page.title }) }}</h2>
			<span class="nw-muted nw-editor-state">{{ stateText }}</span>
			<div class="nw-editor-buttons">
				<div class="nw-mode-switch" role="radiogroup" :aria-label="t('nextwiki', 'Editor mode')">
					<button v-for="m in modes"
						:key="m.id"
						role="radio"
						:aria-checked="editorMode === m.id"
						:class="{ active: editorMode === m.id }"
						:title="m.title"
						@click="editorMode = m.id">
						{{ m.label }}
					</button>
				</div>
				<NcButton :disabled="saving" @click="close">
					{{ t('nextwiki', 'Close') }}
				</NcButton>
				<NcButton :variant="autoPublish ? 'primary' : 'secondary'" :disabled="saving || !changedFromFile" @click="save()">
					{{ t('nextwiki', 'Save') }}
				</NcButton>
				<NcButton v-if="!autoPublish" variant="primary" :disabled="saving" @click="saveAndPublish">
					{{ narrow ? t('nextwiki', 'Publish') : t('nextwiki', 'Save and publish') }}
				</NcButton>
			</div>
		</div>

		<NcNoteCard v-if="resumeDraft" type="info">
			<p>{{ t('nextwiki', 'You have unsaved edits to this page from {when}.', { when: resumeWhen }) }}</p>
			<div class="nw-note-actions">
				<NcButton variant="primary" @click="useDraft">
					{{ t('nextwiki', 'Continue those edits') }}
				</NcButton>
				<NcButton @click="discardDraft">
					{{ t('nextwiki', 'Discard them') }}
				</NcButton>
			</div>
		</NcNoteCard>
		<NcNoteCard v-if="mergeNote" :type="mergeConflicts ? 'warning' : 'info'" :text="mergeNote" />
		<NcNoteCard v-if="error" type="error" :text="error" />

		<div v-if="narrow && editorMode === 'source'" class="nw-version-switch nw-phone-panes" role="tablist">
			<button :class="{ active: phonePane === 'source' }" role="tab" @click="phonePane = 'source'">
				{{ t('nextwiki', 'Markdown') }}
			</button>
			<button :class="{ active: phonePane === 'preview' }" role="tab" @click="phonePane = 'preview'">
				{{ t('nextwiki', 'Preview') }}
			</button>
		</div>

		<div class="nw-editor-panes" :class="{ 'with-preview': editorMode === 'source' && !narrow, 'reading': editorMode === 'reading' }">
			<FormatBar
				v-if="narrow && showSource"
				:can-attach="true"
				@format="codeEditor?.format($event)"
				@files="codeEditor?.insertFiles($event)" />
			<CodeEditor
				v-show="showSource"
				ref="codeEditor"
				v-model="content"
				class="nw-editor-source"
				:mode="editorMode === 'source' ? 'source' : 'live'"
				:links="linkSources"
				:file-url="(path: string) => api.fileUrl(wikiId, path)"
				:extensions="pluginExtensions"
				:on-file="uploadFile"
				:placeholder-text="t('nextwiki', 'Write markdown here. Type [[ to link to another page.')"
				@save="save()" />
			<div v-if="showPreview" class="nw-editor-preview">
				<MarkdownView
					:markdown="debouncedContent"
					:context="previewContext"
					:base-rows="baseRows"
					:load-base="loadBase"
					:load-data="dataRecords"
					:page="{ wikiId, path: detail.page.path, mode: 'working', canWrite: true }"
					:helpers="editorHelpers" />
			</div>
		</div>

		<PublishDialog
			v-if="publishOpen"
			:wiki-id="wikiId"
			:path="detail.page.path"
			@close="publishOpen = false"
			@published="emit('published')" />
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue'
import { ApiError, api, type Conflict, type PageDetail } from '../api.ts'
import { appContext } from '../context.ts'
import { threeWayMerge } from '../merge.ts'
import type { LinkSources } from '../editor/links.ts'
import { patchFrontmatter } from '../editor/frontmatterPatch.ts'
import { type PluginHelpers, editorExtensions, makeHelpers, onPluginsChanged, panels } from '../plugins.ts'
import { parseProperties, splitFrontmatter } from '../render/frontmatter.ts'
import { baseRows, dataRecords, forgetData, pluginPages, resolver, state, updatePage } from '../store.ts'
import { settleSidebar, sidebarView } from '../sidebar.ts'
import { relative } from '../time.ts'
import { useNarrow } from '../composables/narrow.ts'
import CodeEditor from './CodeEditor.vue'
import FormatBar from './FormatBar.vue'
import MarkdownView from './MarkdownView.vue'
import PublishDialog from './PublishDialog.vue'

const props = defineProps<{ wikiId: number, detail: PageDetail }>()
const emit = defineEmits<{ saved: [], published: [], close: [] }>()

/** The file content this editing session started from (merge base). */
const baseContent = ref(props.detail.working?.content ?? '')
const etag = ref<string | null>(props.detail.working?.etag ?? null)
const baseRevId = ref<number | null>(props.detail.head?.id ?? null)
const content = ref(baseContent.value)
const debouncedContent = ref(content.value)
const saving = ref(false)
const error = ref<string | null>(null)
const mergeNote = ref<string | null>(null)
const mergeConflicts = ref(0)
const publishOpen = ref(false)
const editorMode = ref<'live' | 'source' | 'reading'>((localStorage.getItem('nextwiki.editorMode') as 'live' | 'source' | null) ?? 'live')
const narrow = useNarrow()
/** On phones, Source mode shows the markdown or the preview, one at a time. */
const phonePane = ref<'source' | 'preview'>('source')
const codeEditor = ref<InstanceType<typeof CodeEditor> | null>(null)
const showSource = computed(() => editorMode.value !== 'reading' && !(narrow.value && editorMode.value === 'source' && phonePane.value === 'preview'))
const showPreview = computed(() => editorMode.value === 'reading' || (editorMode.value === 'source' && (!narrow.value || phonePane.value === 'preview')))
watch(editorMode, (m) => {
	if (m !== 'reading') {
		localStorage.setItem('nextwiki.editorMode', m)
	}
})
const modes = [
	{ id: 'live' as const, label: t('nextwiki', 'Live preview'), title: t('nextwiki', 'Edit with formatting shown, like Obsidian') },
	{ id: 'source' as const, label: t('nextwiki', 'Source'), title: t('nextwiki', 'Plain markdown with a preview beside it') },
	{ id: 'reading' as const, label: t('nextwiki', 'Reading'), title: t('nextwiki', 'The page as readers will see it') },
]
const draftSavedAt = ref<number | null>(null)
const resumeDraft = ref(!!props.detail.draft?.content && props.detail.draft.content !== baseContent.value)
const resumeWhen = computed(() => (props.detail.draft ? relative(props.detail.draft.updatedAt) : ''))

const changedFromFile = computed(() => content.value !== baseContent.value)
/** This wiki publishes every save, so Save is the only button needed. */
const autoPublish = computed(() => state.current?.wiki.settings?.autoPublish === true)
const stateText = computed(() => {
	if (saving.value) {
		return t('nextwiki', 'Saving…')
	}
	if (!changedFromFile.value) {
		return autoPublish.value ? t('nextwiki', 'Saving publishes right away') : t('nextwiki', 'No unsaved changes')
	}
	if (draftSavedAt.value) {
		return t('nextwiki', 'Your edits are kept privately until you save')
	}
	return t('nextwiki', 'Unsaved changes')
})

const previewContext = computed(() => appContext(props.wikiId, props.detail.page.path, 'working'))

const linkSources: LinkSources = {
	targets: linkTargets,
	resolve: (target) => resolver.value.resolve(target, props.detail.page.path),
	loadNote: (path) => api.content(props.wikiId, path, 'working').catch(() => null),
}

/**
 * Plugin helpers while editing. Property changes to the page being edited
 * go into the editor's text and are saved with it; changes to other pages
 * go to their working copies as usual.
 */
const baseHelpers = makeHelpers(props.wikiId, true, {
	pages: pluginPages,
	loadNote: (path) => api.content(props.wikiId, path, 'working').catch(() => null),
	notify: (message, type) => (type === 'error' ? showError(message) : showSuccess(message)),
	refresh: () => undefined,
	onDataWritten: () => forgetData(),
	renderContext: () => previewContext.value,
})
const editorHelpers: PluginHelpers = {
	...baseHelpers,
	async setProperties(path, patch, message) {
		if (path === props.detail.page.path) {
			content.value = patchFrontmatter(content.value, patch)
			return
		}
		await baseHelpers.setProperties(path, patch, message)
	},
}

const pluginExtensions = editorExtensions({
	wikiId: props.wikiId,
	path: props.detail.page.path,
	frontmatter: {},
	mode: 'working',
	canWrite: true,
	helpers: editorHelpers,
})

// Properties of the text being edited, recomputed only when the frontmatter itself changes.
const frontmatterRaw = computed(() => splitFrontmatter(debouncedContent.value).raw)
const editingPage = computed(() => ({
	wikiId: props.wikiId,
	path: props.detail.page.path,
	mode: 'working' as const,
	canWrite: true,
	frontmatter: parseProperties(frontmatterRaw.value).properties,
}))
const pluginVersion = ref(0)
const stopPlugins = onPluginsChanged(() => pluginVersion.value++)
onBeforeUnmount(stopPlugins)
const sidePanels = computed(() => (pluginVersion.value >= 0 ? panels(editingPage.value) : []))

// The sidebar shows the plugins' panels while editing, for the text being edited.
watchEffect(() => {
	sidebarView.value = {
		title: props.detail.page.title,
		subtitle: props.detail.page.path,
		page: editingPage.value,
		helpers: editorHelpers,
		panels: sidePanels.value,
	}
})
settleSidebar(`${props.wikiId}:${props.detail.page.path}`, sidePanels.value, editingPage.value)

function linkTargets() {
	const pages = state.current?.pages ?? []
	const counts = new Map<string, number>()
	for (const page of pages) {
		counts.set(page.name.toLowerCase(), (counts.get(page.name.toLowerCase()) ?? 0) + 1)
	}
	return pages.map((page) => ({
		label: (counts.get(page.name.toLowerCase()) ?? 0) > 1 ? page.path.replace(/\.md$/i, '') : page.name,
		detail: page.title !== page.name ? page.title : page.path.includes('/') ? page.path.slice(0, page.path.lastIndexOf('/')) : undefined,
	}))
}

async function uploadFile(file: File): Promise<string | null> {
	try {
		const uploaded = await api.upload(props.wikiId, file, props.detail.page.path)
		if (state.current && !state.current.files.includes(uploaded.path)) {
			state.current.files.push(uploaded.path)
		}
		const useMarkdown = state.current?.obsidian.useMarkdownLinks
		const image = file.type.startsWith('image/')
		if (useMarkdown) {
			const url = uploaded.path.split('/').map(encodeURIComponent).join('/')
			return `${image ? '!' : ''}[${uploaded.name}](${url})`
		}
		return `${image ? '!' : ''}[[${uploaded.name}]]`
	} catch (e) {
		showError(t('nextwiki', 'Could not upload {name}: {error}', { name: file.name, error: e instanceof Error ? e.message : String(e) }))
		return null
	}
}

function loadBase(path: string) {
	return api.fileText(props.wikiId, path)
}

// Private autosave: the vault file only changes when the user saves.
let draftTimer: ReturnType<typeof setTimeout> | undefined
let previewTimer: ReturnType<typeof setTimeout> | undefined
watch(content, (value) => {
	clearTimeout(previewTimer)
	previewTimer = setTimeout(() => {
		debouncedContent.value = value
	}, 250)
	if (resumeDraft.value) {
		return
	}
	clearTimeout(draftTimer)
	draftTimer = setTimeout(() => saveDraft(value), 2000)
})

async function saveDraft(value: string) {
	if (value === baseContent.value) {
		return
	}
	try {
		await api.putDraft(props.wikiId, props.detail.page.path, value, baseRevId.value, etag.value)
		draftSavedAt.value = Date.now()
	} catch {
		// Autosave is best effort; Save reports real errors.
	}
}

function useDraft() {
	const draft = props.detail.draft
	if (!draft?.content) {
		return
	}
	resumeDraft.value = false
	// The draft may be based on an older file version; Save will detect that
	// and merge, using the draft's base etag.
	etag.value = draft.baseEtag ?? etag.value
	content.value = draft.content
}

async function discardDraft() {
	resumeDraft.value = false
	await api.deleteDraft(props.wikiId, props.detail.page.path).catch(() => undefined)
}

async function save(message?: string): Promise<boolean> {
	if (!changedFromFile.value && !mergeNote.value) {
		return true
	}
	if (/^<{7} your version$/m.test(content.value)) {
		error.value = t('nextwiki', 'Resolve the marked conflicts before saving.')
		return false
	}
	saving.value = true
	error.value = null
	clearTimeout(draftTimer)
	try {
		const result = await api.savePage(props.wikiId, props.detail.page.path, content.value, etag.value, message)
		baseContent.value = result.working.content
		etag.value = result.working.etag
		baseRevId.value = result.head?.id ?? baseRevId.value
		mergeNote.value = null
		mergeConflicts.value = 0
		draftSavedAt.value = null
		updatePage(result.page)
		emit('saved')
		return true
	} catch (e) {
		if (e instanceof ApiError && e.status === 409 && e.data.conflict) {
			handleConflict(e.data.conflict as Conflict)
		} else {
			error.value = e instanceof Error ? e.message : String(e)
		}
		return false
	} finally {
		saving.value = false
	}
}

function handleConflict(conflict: Conflict) {
	const merged = threeWayMerge(baseContent.value, content.value, conflict.content)
	baseContent.value = conflict.content
	etag.value = conflict.etag
	baseRevId.value = conflict.revisionId
	content.value = merged.text
	mergeConflicts.value = merged.conflicts
	mergeNote.value = merged.conflicts
		? t('nextwiki', 'Someone saved this page while you were editing. Both versions are combined below; {count} places where you both changed the same lines are marked with <<<<<<< and >>>>>>>. Pick what to keep there, then save again.', { count: merged.conflicts })
		: t('nextwiki', 'Someone saved this page while you were editing. Their changes are combined with yours below. Check the result, then save again.')
}

async function saveAndPublish() {
	if (await save()) {
		publishOpen.value = true
	}
}

async function close() {
	clearTimeout(draftTimer)
	if (changedFromFile.value && !resumeDraft.value) {
		await saveDraft(content.value)
		showSuccess(t('nextwiki', 'Your unsaved edits are kept. They are offered again the next time you edit this page.'))
	}
	emit('close')
}

function beforeUnload(event: BeforeUnloadEvent) {
	if (changedFromFile.value && !draftSavedAt.value) {
		event.preventDefault()
	}
}

onMounted(() => window.addEventListener('beforeunload', beforeUnload))
onBeforeUnmount(() => {
	window.removeEventListener('beforeunload', beforeUnload)
	clearTimeout(draftTimer)
	clearTimeout(previewTimer)
})
</script>
