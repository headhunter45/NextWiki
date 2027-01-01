<!--
  - SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div v-if="indexing && active" class="nw-index-progress" role="status">
		<p>
			<strong>{{ n('nextwiki', 'Reading {done} of {total} page…', 'Reading {done} of {total} pages…', indexing.total, { done: indexing.done, total: indexing.total }) }}</strong>
		</p>
		<NcProgressBar :value="indexing.total ? Math.round(indexing.done * 100 / indexing.total) : 0" size="medium" />
		<p class="nw-muted">
			{{ t('nextwiki', 'Pages appear as they are read. You can keep working or leave: reading carries on in the background.') }}
		</p>
	</div>
	<NcNoteCard v-else-if="indexing && indexing.state === 'failed'" type="error" class="nw-index-progress">
		<p>{{ t('nextwiki', 'Reading the wiki\'s pages stopped after {done} of {total}: {error}', { done: indexing.done, total: indexing.total, error: indexing.error ?? '' }) }}</p>
		<NcButton v-if="canEdit" @click="restart">{{ t('nextwiki', 'Read the pages again') }}</NcButton>
	</NcNoteCard>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcProgressBar from '@nextcloud/vue/components/NcProgressBar'
import { computed, onBeforeUnmount, watch } from 'vue'
import { api } from '../api.ts'
import { canEdit, refreshPages, state } from '../store.ts'

const indexing = computed(() => state.current?.indexing ?? null)
const active = computed(() => indexing.value?.state === 'queued' || indexing.value?.state === 'running')

let following: number | null = null
let stopped = false
onBeforeUnmount(() => {
	stopped = true
})

/**
 * Moves indexing along while the wiki is open, a chunk at a time, and
 * refreshes the page list as pages come in. The server also finishes it in
 * the background when nobody is here.
 */
async function follow(wikiId: number) {
	if (following === wikiId) {
		return
	}
	following = wikiId
	let steps = 0
	try {
		while (!stopped && state.current?.wiki.id === wikiId) {
			const before = state.current.indexing
			if (!before || (before.state !== 'queued' && before.state !== 'running')) {
				break
			}
			const next = await api.stepIndexJob(wikiId)
			if (state.current?.wiki.id !== wikiId) {
				break
			}
			state.current.indexing = next
			steps++
			if (next?.state === 'done') {
				await refreshPages()
				showSuccess(n('nextwiki', 'Read {count} page', 'Read {count} pages', next.total, { count: next.total }))
				break
			}
			if (next?.state === 'failed') {
				await refreshPages()
				break
			}
			if (steps % 5 === 0) {
				// Show the pages read so far without reloading the list on every chunk.
				await refreshPages()
			}
			if (!next || next.done === before.done) {
				// The background job is working on it; look again shortly.
				await new Promise((resolve) => setTimeout(resolve, 3000))
			}
		}
	} catch (e) {
		showError(t('nextwiki', 'Could not check on reading the pages: {error}. It carries on in the server; open the wiki again to see how far it is.', { error: e instanceof Error ? e.message : String(e) }))
	} finally {
		following = null
	}
}

async function restart() {
	const wikiId = state.current?.wiki.id
	if (!wikiId) {
		return
	}
	try {
		const next = await api.reindex(wikiId)
		if (state.current?.wiki.id === wikiId) {
			state.current.indexing = next
		}
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	}
}

watch(() => [state.current?.wiki.id, active.value] as const, ([wikiId, isActive]) => {
	if (wikiId && isActive) {
		follow(wikiId)
	}
}, { immediate: true })
</script>
