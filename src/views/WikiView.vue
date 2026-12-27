<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-page">
		<NcLoadingIcon v-if="state.loading" :size="32" />
		<NcNoteCard v-else-if="state.error" type="error" :text="state.error" />
		<template v-else-if="state.current">
			<h2>{{ state.current.wiki.title }}</h2>
			<p class="nw-muted">
				{{ t('nextwiki', 'Folder: {path}', { path: state.current.rootPath }) }}
			</p>
			<NcEmptyContent v-if="!state.current.pages.length" :name="t('nextwiki', 'No pages yet')" :description="t('nextwiki', 'Create the first page, or add markdown files to the folder.')">
				<template #action>
					<NcButton variant="primary" @click="createHome">
						{{ t('nextwiki', 'Create a home page') }}
					</NcButton>
				</template>
			</NcEmptyContent>
			<template v-else>
				<p>{{ t('nextwiki', 'Pick a page on the left, or set a home page in the wiki settings so this view opens it.') }}</p>
				<h3>{{ t('nextwiki', 'Recently changed') }}</h3>
				<ul class="nw-recent">
					<li v-for="page in recent" :key="page.id">
						<RouterLink :to="{ name: 'page', params: { wikiId, path: page.path } }">
							{{ page.title }}
						</RouterLink>
						<span class="nw-muted">{{ page.path }}</span>
						<span v-if="!page.publishedRevId" class="nw-badge">{{ t('nextwiki', 'Draft only') }}</span>
						<span v-else-if="page.unpublishedChanges" class="nw-badge">{{ t('nextwiki', 'Unpublished changes') }}</span>
					</li>
				</ul>
			</template>
		</template>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api.ts'
import { openWiki, state, updatePage } from '../store.ts'

const props = defineProps<{ wikiId: number }>()
const router = useRouter()

const recent = computed(() => [...(state.current?.pages ?? [])].sort((a, b) => b.mtime - a.mtime).slice(0, 15))

watch(() => props.wikiId, async (id) => {
	await openWiki(id)
	const home = state.current?.wiki.homePage
	if (home && state.current?.pages.some((p) => p.path === home)) {
		router.replace({ name: 'page', params: { wikiId: id, path: home } })
	}
}, { immediate: true })

async function createHome() {
	const page = await api.createPage(props.wikiId, 'Home.md', '# Home\n\nWelcome to the wiki.\n')
	updatePage(page)
	await api.updateWiki(props.wikiId, { homePage: page.path })
	await openWiki(props.wikiId, true)
	router.push({ name: 'page', params: { wikiId: props.wikiId, path: page.path }, query: { edit: '1' } })
}
</script>
