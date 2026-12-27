<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-history">
		<div class="nw-editor-toolbar">
			<h2>{{ t('nextwiki', 'History of {title}', { title: detail.page.title }) }}</h2>
			<div class="nw-editor-buttons">
				<NcButton @click="emit('close')">
					{{ t('nextwiki', 'Back to the page') }}
				</NcButton>
			</div>
		</div>
		<NcLoadingIcon v-if="loading" :size="32" />
		<NcNoteCard v-else-if="error" type="error" :text="error" />
		<div v-else class="nw-history-body">
			<ul class="nw-history-list">
				<li v-for="(rev, i) in revisions" :key="rev.id" :class="{ active: selected?.id === rev.id }">
					<button @click="select(rev, revisions[i + 1])">
						<span class="nw-history-when" :title="absolute(rev.updatedAt)">{{ relative(rev.updatedAt) }}</span>
						<span class="nw-history-who">{{ rev.author ?? t('nextwiki', 'unknown') }} · {{ sourceLabel(rev.source) }}</span>
						<span v-if="rev.message" class="nw-history-message">{{ rev.message }}</span>
						<span class="nw-history-badges">
							<span v-if="rev.id === detail.page.publishedRevId" class="nw-badge">{{ t('nextwiki', 'Published') }}</span>
							<span v-else-if="rev.pinned" class="nw-badge nw-badge-muted">{{ t('nextwiki', 'Published earlier') }}</span>
							<span v-if="rev.id === detail.page.headRevId" class="nw-badge nw-badge-muted">{{ t('nextwiki', 'Current') }}</span>
						</span>
					</button>
				</li>
			</ul>
			<div v-if="selected" class="nw-history-detail">
				<div class="nw-history-actions">
					<NcButton v-if="canEdit && selected.id !== detail.page.headRevId && !detail.deleted" :disabled="busy" @click="restore">
						{{ t('nextwiki', 'Restore this version') }}
					</NcButton>
					<NcButton v-if="canEdit && selected.id !== detail.page.publishedRevId" variant="primary" :disabled="busy" @click="publishOpen = true">
						{{ t('nextwiki', 'Publish this version') }}
					</NcButton>
					<label class="nw-history-toggle">
						<input v-model="showDiff" type="checkbox">
						{{ t('nextwiki', 'Show changes from the version before') }}
					</label>
				</div>
				<DiffView v-if="showDiff" :before="previousContent" :after="selectedContent" />
				<pre v-else class="nw-history-source">{{ selectedContent }}</pre>
			</div>
		</div>
		<PublishDialog
			v-if="publishOpen && selected"
			:wiki-id="wikiId"
			:path="detail.page.path"
			:revision-id="selected.id"
			@close="publishOpen = false"
			@published="onPublished" />
	</div>
</template>

<script setup lang="ts">
import { canEdit } from '../store.ts'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { onMounted, ref } from 'vue'
import { api, type PageDetail, type Revision } from '../api.ts'
import { absolute, relative } from '../time.ts'
import DiffView from './DiffView.vue'
import PublishDialog from './PublishDialog.vue'

const props = defineProps<{ wikiId: number, detail: PageDetail }>()
const emit = defineEmits<{ close: [], changed: [] }>()

const revisions = ref<Revision[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const selected = ref<Revision | null>(null)
const selectedContent = ref('')
const previousContent = ref('')
const showDiff = ref(true)
const busy = ref(false)
const publishOpen = ref(false)
const contentCache = new Map<number, string>()

function sourceLabel(source: Revision['source']): string {
	return {
		web: t('nextwiki', 'wiki editor'),
		sync: t('nextwiki', 'outside edit (Files, sync or Obsidian)'),
		plugin: t('nextwiki', 'plugin'),
		import: t('nextwiki', 'first import'),
		restore: t('nextwiki', 'restored'),
	}[source] ?? source
}

async function contentOf(rev: Revision): Promise<string> {
	const cached = contentCache.get(rev.id)
	if (cached !== undefined) {
		return cached
	}
	const { content } = await api.revision(props.wikiId, props.detail.page.path, rev.id)
	contentCache.set(rev.id, content)
	return content
}

async function select(rev: Revision, previous?: Revision) {
	selected.value = rev
	try {
		const [current, before] = await Promise.all([contentOf(rev), previous ? contentOf(previous) : Promise.resolve('')])
		if (selected.value?.id === rev.id) {
			selectedContent.value = current
			previousContent.value = before
		}
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	}
}

async function load() {
	loading.value = true
	try {
		revisions.value = await api.revisions(props.wikiId, props.detail.page.path)
		if (revisions.value.length) {
			await select(revisions.value[0], revisions.value[1])
		}
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		loading.value = false
	}
}

async function restore() {
	if (!selected.value) {
		return
	}
	busy.value = true
	try {
		await api.restore(props.wikiId, props.detail.page.path, selected.value.id)
		showSuccess(t('nextwiki', 'Restored. The page now has this version as its newest saved version; publish it when you are ready.'))
		emit('changed')
		await load()
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	} finally {
		busy.value = false
	}
}

async function onPublished() {
	publishOpen.value = false
	emit('changed')
	await load()
}

onMounted(load)
</script>
