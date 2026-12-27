<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcAppNavigationItem
		:name="node.label"
		:to="node.page ? { name: 'page', params: { wikiId, path: node.page.path } } : undefined"
		:allow-collapse="node.children.length > 0"
		:open="open"
		:class="{ 'nw-tree-unpublished': node.page && !node.page.publishedRevId }"
		@update:open="open = $event">
		<template #icon>
			<FolderIcon v-if="!node.page" :size="20" />
			<HomeIcon v-else-if="node.home" :size="20" />
			<FileDocumentEditIcon v-else-if="node.page.unpublishedChanges" :size="20" />
			<FileDocumentIcon v-else :size="20" />
		</template>
		<template v-if="node.children.length" #default>
			<PageTreeNode v-for="child in node.children" :key="child.key" :node="child" :wiki-id="wikiId" />
		</template>
	</NcAppNavigationItem>
</template>

<script setup lang="ts">
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import { ref } from 'vue'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import FileDocumentEditIcon from 'vue-material-design-icons/FileDocumentEdit.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import HomeIcon from 'vue-material-design-icons/Home.vue'
import type { TreeNode } from '../tree.ts'

defineOptions({ name: 'PageTreeNode' })

const props = defineProps<{
	node: TreeNode
	wikiId: number
}>()

const open = ref(props.node.depth === 0 && props.node.children.length < 20)
</script>
