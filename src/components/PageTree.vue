<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<PageTreeNode v-for="node in tree" :key="node.key" :node="node" :wiki-id="wikiId" />
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { PageInfo } from '../api.ts'
import { buildTree } from '../tree.ts'
import PageTreeNode from './PageTreeNode.vue'

const props = defineProps<{
	wikiId: number
	pages: PageInfo[]
	homePage: string | null
	folderNotes?: 'beside' | 'inside'
}>()

const tree = computed(() => buildTree(props.pages, props.homePage, props.folderNotes ?? 'beside'))
</script>
