<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-public-page">
		<p v-if="site.error" class="nw-muted">
			{{ t('nextwiki', 'This wiki is not available.') }}
		</p>
		<template v-else-if="!currentPath">
			<h1>{{ site.title }}</h1>
			<p v-if="!site.pages.length" class="nw-muted">
				{{ t('nextwiki', 'Nothing has been published here yet.') }}
			</p>
			<ul v-else class="nw-public-index">
				<li v-for="page in site.pages" :key="page.path">
					<RouterLink :to="`/${encodePath(page.address ?? page.path)}`">
						{{ page.title }}
					</RouterLink>
				</li>
			</ul>
		</template>
		<p v-else-if="missing" class="nw-muted">
			{{ t('nextwiki', 'This page does not exist or is not published.') }}
		</p>
		<template v-else-if="markdown !== null">
			<h1>{{ title }}</h1>
			<MarkdownView
				:markdown="markdown"
				:context="context"
				:base-rows="publicBaseRows"
				:load-base="loadBase"
				:router-base="siteBase()" />
		</template>
	</div>
</template>

<script setup lang="ts">
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import MarkdownView from '../components/MarkdownView.vue'
import { encodePath, publicContext } from '../publicContext.ts'
import { useRouter } from 'vue-router'
import { apiBase, loadPublished, pageAt, publicBaseRows, publicSite, site, siteBase } from '../publicStore.ts'

const props = defineProps<{ path: string }>()

const markdown = ref<string | null>(null)
const missing = ref(false)

const router = useRouter()
/** The wiki path of the page at this address (a permalink or a path). */
const currentPath = computed(() => (props.path ? (pageAt(props.path)?.path ?? props.path) : (site.homePage || '')))
const title = computed(() => site.pages.find((p) => p.path === currentPath.value)?.title ?? currentPath.value.replace(/^.*\//, '').replace(/\.md$/i, ''))
const context = computed(() => publicContext(publicSite(), currentPath.value))

async function load() {
	markdown.value = null
	missing.value = false
	if (!currentPath.value) {
		return
	}
	const address = props.path ? pageAt(props.path)?.address : undefined
	if (address && address !== props.path) {
		// Reached by its path: show the page's own address instead.
		router.replace(`/${encodePath(address)}`)
	}
	const content = await loadPublished(currentPath.value)
	if (content === null) {
		missing.value = true
	} else {
		markdown.value = content
		document.title = `${title.value} - ${site.title}`
	}
}

async function loadBase(path: string): Promise<string> {
	const { data } = await axios.get(`${apiBase()}/file`, { params: { path }, responseType: 'text', transformResponse: (r: string) => r })
	return data
}

watch(currentPath, load, { immediate: true })
</script>
