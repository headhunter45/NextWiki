<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-public-node">
		<RouterLink v-if="node.page" :to="`/${encodePath(addressOf(node.page.path))}`" active-class="active">
			{{ node.label }}
		</RouterLink>
		<span v-else class="nw-public-folder">{{ node.label }}</span>
		<div v-if="node.children.length" class="nw-public-children">
			<PublicTreeNode v-for="child in node.children" :key="child.key" :node="child" />
		</div>
	</div>
</template>

<script setup lang="ts">
import { encodePath } from '../publicContext.ts'
import { addressOf } from '../publicStore.ts'
import type { TreeNode } from '../tree.ts'

defineOptions({ name: 'PublicTreeNode' })
defineProps<{ node: TreeNode }>()
</script>
