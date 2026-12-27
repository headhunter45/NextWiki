<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-public">
		<nav class="nw-public-nav" :aria-label="t('nextwiki', 'Pages')">
			<RouterLink class="nw-public-title" to="/">
				{{ site.title || title }}
			</RouterLink>
			<PublicTreeNode v-for="node in tree" :key="node.key" :node="node" />
		</nav>
		<main class="nw-public-main">
			<RouterView v-if="site.loaded" />
		</main>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, onMounted } from 'vue'
import PublicTreeNode from './components/PublicTreeNode.vue'
import { loadSite, site, treePages } from './publicStore.ts'
import { buildTree } from './tree.ts'

const props = defineProps<{ slug: string, title: string }>()

const tree = computed(() => buildTree(treePages(), site.homePage))

onMounted(() => loadSite(props.slug))
</script>
