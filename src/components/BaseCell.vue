<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<span v-if="!cell" />
	<span v-else-if="cell.error" class="nw-base-cell-error" :title="cell.error">!</span>
	<a v-else-if="cell.link" :href="link(cell.link)">{{ cell.text }}</a>
	<input v-else-if="typeof cell.value === 'boolean'" type="checkbox" :checked="cell.value" disabled>
	<span v-else>{{ cell.text }}</span>
</template>

<script setup lang="ts">
import type { Cell } from '../render/bases/engine.ts'

defineProps<{
	cell: Cell | undefined
	link: (target: string) => string
}>()
</script>
