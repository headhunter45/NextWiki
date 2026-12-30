<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-change-row nw-change-folder" :style="{ paddingInlineStart: `${12 + depth * 24}px` }">
		<button
			type="button"
			class="nw-change-expand"
			:aria-expanded="expanded"
			:aria-label="expanded ? t('nextwiki', 'Collapse {folder}', { folder: folder.name }) : t('nextwiki', 'Expand {folder}', { folder: folder.name })"
			@click="emit('expand')">
			<ChevronDownIcon v-if="expanded" :size="20" />
			<ChevronRightIcon v-else :size="20" />
		</button>
		<label class="nw-change-check">
			<input
				ref="box"
				type="checkbox"
				:checked="state === 'all'"
				:aria-label="t('nextwiki', 'Select everything in {folder}', { folder: folder.name })"
				@change="emit('select', ($event.target as HTMLInputElement).checked)">
			<FolderOutlineIcon :size="20" />
			<span class="nw-change-title">{{ folder.name }}</span>
		</label>
		<span class="nw-muted">{{ n('nextwiki', '{count} change', '{count} changes', folder.ids.length, { count: folder.ids.length }) }}</span>
	</div>
</template>

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import { ref, watchEffect } from 'vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import FolderOutlineIcon from 'vue-material-design-icons/FolderOutline.vue'
import type { ChangeFolder } from '../changes.ts'

const props = defineProps<{ folder: ChangeFolder, depth: number, expanded: boolean, state: 'none' | 'some' | 'all' }>()
const emit = defineEmits<{ expand: [], select: [value: boolean] }>()

// Ticking a folder selects everything below it; some selected shows as a dash.
const box = ref<HTMLInputElement | null>(null)
watchEffect(() => {
	if (box.value) {
		box.value.indeterminate = props.state === 'some'
	}
})
</script>
