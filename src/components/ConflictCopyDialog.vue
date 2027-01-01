<!--
  - SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog :name="t('nextwiki', 'Conflicting copy of this page')" size="large" :open="true" @update:open="!$event && emit('close')">
		<p>
			{{ t('nextwiki', 'Two people changed “{title}” at the same time, so the desktop client saved the other change as {file} ({when}). Pick what the page should say; the copy then moves to the trash.', { title, file: fileName, when: absolute(copy.mtime) }) }}
		</p>
		<NcLoadingIcon v-if="!loaded && !error" />
		<template v-else-if="loaded">
			<div class="nw-version-switch" role="tablist">
				<button :class="{ active: view === 'diff' }" role="tab" @click="view = 'diff'">
					{{ t('nextwiki', 'Differences') }}
				</button>
				<button :class="{ active: view === 'merge' }" role="tab" @click="startMerge">
					{{ t('nextwiki', 'Merge both') }}
				</button>
			</div>
			<template v-if="view === 'diff'">
				<p class="nw-muted">
					{{ t('nextwiki', 'Removed lines are only in the page; added lines are only in the copy.') }}
				</p>
				<DiffView :before="pageText" :after="copyText" />
			</template>
			<template v-else>
				<p class="nw-muted">
					{{ mergeNote }}
				</p>
				<textarea v-model="merged" class="nw-merge-text" spellcheck="false" :aria-label="t('nextwiki', 'Merged text')" />
			</template>
		</template>
		<NcNoteCard v-if="error" type="error" :text="error" />
		<template #actions>
			<NcButton :disabled="busy" @click="resolve(null)">
				{{ t('nextwiki', 'Keep the page') }}
			</NcButton>
			<NcButton v-if="view === 'diff'" :disabled="busy || !loaded" @click="resolve(copyText)">
				{{ t('nextwiki', 'Use the copy') }}
			</NcButton>
			<NcButton v-else variant="primary" :disabled="busy || markersLeft" @click="resolve(merged)">
				{{ t('nextwiki', 'Save the merge') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, onMounted, ref } from 'vue'
import { api, type ConflictCopy, type PageDetail } from '../api.ts'
import { hasConflictMarkers, threeWayMerge } from '../merge.ts'
import { absolute } from '../time.ts'
import DiffView from './DiffView.vue'

const props = defineProps<{ wikiId: number, detail: PageDetail, copy: ConflictCopy, title: string }>()
const emit = defineEmits<{ close: [], resolved: [] }>()

const fileName = computed(() => props.copy.path.split('/').pop() ?? props.copy.path)
const pageText = computed(() => props.detail.working?.content ?? '')
const copyText = ref('')
const baseText = ref<string | null>(null)
const loaded = ref(false)
const view = ref<'diff' | 'merge'>('diff')
const merged = ref('')
const conflicts = ref(0)
const busy = ref(false)
const error = ref<string | null>(null)

const markersLeft = computed(() => hasConflictMarkers(merged.value))
const mergeNote = computed(() => {
	if (baseText.value === null) {
		return t('nextwiki', 'The page has no earlier version to compare with, so every line that differs is marked with <<<<<<< and >>>>>>>. Keep what you want there, then save.')
	}
	return conflicts.value > 0
		? t('nextwiki', 'Both versions are combined below. {count} places where both changed the same lines are marked with <<<<<<< and >>>>>>>; keep what you want there, then save.', { count: conflicts.value })
		: t('nextwiki', 'Both versions are combined below. Check the text, then save.')
})

onMounted(async () => {
	try {
		const result = await api.conflictCopy(props.wikiId, props.detail.page.path, props.copy.path)
		copyText.value = result.content
		baseText.value = result.base
		loaded.value = true
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	}
})

function startMerge() {
	if (view.value !== 'merge') {
		// With no common version, merge from nothing so every difference is marked.
		const outcome = threeWayMerge(baseText.value ?? '', pageText.value, copyText.value, { yours: 'this page', theirs: 'conflicted copy' })
		merged.value = outcome.text
		conflicts.value = outcome.conflicts
	}
	view.value = 'merge'
}

async function resolve(content: string | null) {
	busy.value = true
	error.value = null
	try {
		await api.resolveConflictCopy(props.wikiId, props.detail.page.path, props.copy.path, content, props.detail.working?.etag ?? null)
		showSuccess(content === null ? t('nextwiki', 'Kept the page and moved the copy to the trash') : t('nextwiki', 'Saved the page and moved the copy to the trash'))
		emit('resolved')
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.nw-merge-text {
	width: 100%;
	min-height: 50vh;
	font-family: var(--font-face-monospace, monospace);
	font-size: 0.9em;
	white-space: pre;
	tab-size: 4;
}
</style>
