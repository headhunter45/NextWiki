<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<details v-if="isContainer" class="nw-json" :open="open">
		<summary>
			<span class="nw-json-key">{{ name }}</span>
			<span class="nw-muted">{{ size }}</span>
		</summary>
		<JsonTree v-for="[key, child] in entries" :key="key" :name="key" :value="child" :open="false" />
	</details>
	<div v-else class="nw-json nw-json-leaf">
		<span class="nw-json-key">{{ name }}</span>: <span :class="`nw-json-${typeof value}`">{{ JSON.stringify(value) }}</span>
	</div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

defineOptions({ name: 'JsonTree' })

const props = defineProps<{ name: string, value: unknown, open: boolean }>()

const isContainer = computed(() => props.value !== null && typeof props.value === 'object')
const size = computed(() => (Array.isArray(props.value) ? `[${props.value.length}]` : `(${entries.value.length})`))
const entries = computed(() => (isContainer.value ? Object.entries(props.value as Record<string, unknown>) : []))
</script>
