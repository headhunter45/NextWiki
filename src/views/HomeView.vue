<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-page nw-home">
		<h2>{{ t('nextwiki', 'Wikis') }}</h2>
		<p class="nw-muted">
			{{ t('nextwiki', 'A wiki is a folder in your files. It stays a plain Obsidian vault: NextWiki adds history, a published version of each page and public pages, and never changes the folder layout.') }}
		</p>

		<ul v-if="state.wikis.length" class="nw-wiki-list">
			<li v-for="wiki in state.wikis" :key="wiki.id">
				<RouterLink :to="{ name: 'wiki', params: { wikiId: wiki.id } }">
					<BookOpenVariantIcon :size="20" />
					<span>{{ wiki.title }}</span>
				</RouterLink>
				<span v-if="wiki.publicEnabled" class="nw-badge">{{ t('nextwiki', 'Public site on') }}</span>
			</li>
		</ul>
		<NcEmptyContent v-else-if="state.wikisLoaded" :name="t('nextwiki', 'No wikis yet')" :description="t('nextwiki', 'Pick a folder below to start one. An existing Obsidian vault works as is.')">
			<template #icon>
				<BookMultipleIcon />
			</template>
		</NcEmptyContent>

		<form class="nw-create" @submit.prevent="create">
			<h3>{{ t('nextwiki', 'Add a wiki') }}</h3>
			<NcTextField v-model="folder" :label="t('nextwiki', 'Folder in your files')" :placeholder="t('nextwiki', 'For example Documents/Team wiki')" :helper-text="t('nextwiki', 'Created if it does not exist yet.')" />
			<NcTextField v-model="title" :label="t('nextwiki', 'Title (optional)')" />
			<NcNoteCard v-if="error" type="error" :text="error" />
			<NcButton type="submit" variant="primary" :disabled="!folder.trim() || busy">
				{{ busy ? t('nextwiki', 'Indexing pages…') : t('nextwiki', 'Add wiki') }}
			</NcButton>
		</form>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import BookMultipleIcon from 'vue-material-design-icons/BookMultiple.vue'
import BookOpenVariantIcon from 'vue-material-design-icons/BookOpenVariant.vue'
import { api } from '../api.ts'
import { loadWikis, state } from '../store.ts'

const router = useRouter()
const folder = ref('')
const title = ref('')
const busy = ref(false)
const error = ref<string | null>(null)

async function create() {
	busy.value = true
	error.value = null
	try {
		const { wiki } = await api.createWiki(folder.value.trim(), title.value.trim() || undefined)
		await loadWikis()
		folder.value = ''
		title.value = ''
		router.push({ name: 'wiki', params: { wikiId: wiki.id } })
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>
