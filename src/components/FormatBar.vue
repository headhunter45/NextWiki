<!--
  - SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-format-bar" role="toolbar" :aria-label="t('nextwiki', 'Formatting')">
		<button v-for="item in items"
			:key="item.action"
			type="button"
			:title="item.label"
			:aria-label="item.label"
			@mousedown.prevent
			@click="emit('format', item.action)">
			<component :is="item.icon" :size="20" />
		</button>
		<button v-if="canAttach"
			type="button"
			:title="t('nextwiki', 'Attach a file or photo')"
			:aria-label="t('nextwiki', 'Attach a file or photo')"
			@mousedown.prevent
			@click="picker?.click()">
			<PaperclipIcon :size="20" />
		</button>
		<input ref="picker"
			type="file"
			multiple
			hidden
			@change="onPick">
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { ref } from 'vue'
import CheckboxMarkedOutlineIcon from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import FormatBoldIcon from 'vue-material-design-icons/FormatBold.vue'
import FormatHeaderPoundIcon from 'vue-material-design-icons/FormatHeaderPound.vue'
import FormatItalicIcon from 'vue-material-design-icons/FormatItalic.vue'
import FormatListBulletedIcon from 'vue-material-design-icons/FormatListBulleted.vue'
import LinkVariantIcon from 'vue-material-design-icons/LinkVariant.vue'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import RedoIcon from 'vue-material-design-icons/Redo.vue'
import UndoIcon from 'vue-material-design-icons/Undo.vue'
import type { FormatAction } from '../editor/format.ts'

defineProps<{ canAttach: boolean }>()
const emit = defineEmits<{ format: [action: FormatAction | 'undo' | 'redo'], files: [files: File[]] }>()

const picker = ref<HTMLInputElement | null>(null)

const items = [
	{ action: 'bold' as const, label: t('nextwiki', 'Bold'), icon: FormatBoldIcon },
	{ action: 'italic' as const, label: t('nextwiki', 'Italic'), icon: FormatItalicIcon },
	{ action: 'heading' as const, label: t('nextwiki', 'Heading'), icon: FormatHeaderPoundIcon },
	{ action: 'list' as const, label: t('nextwiki', 'List'), icon: FormatListBulletedIcon },
	{ action: 'task' as const, label: t('nextwiki', 'Checklist'), icon: CheckboxMarkedOutlineIcon },
	{ action: 'link' as const, label: t('nextwiki', 'Link to a page'), icon: LinkVariantIcon },
	{ action: 'undo' as const, label: t('nextwiki', 'Undo'), icon: UndoIcon },
	{ action: 'redo' as const, label: t('nextwiki', 'Redo'), icon: RedoIcon },
]

function onPick(event: Event) {
	const input = event.target as HTMLInputElement
	if (input.files?.length) {
		emit('files', Array.from(input.files))
	}
	input.value = ''
}
</script>

<style scoped>
.nw-format-bar {
	display: flex;
	gap: 2px;
	overflow-x: auto;
	padding: 4px;
	border: 1px solid var(--color-border-dark);
	border-bottom: 0;
	border-radius: var(--border-radius-large, 8px) var(--border-radius-large, 8px) 0 0;
	background: var(--color-main-background);
}
.nw-format-bar button {
	flex: 0 0 auto;
	width: 44px;
	height: 44px;
	min-height: 44px;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: var(--border-radius-element, 8px);
	background: transparent;
	display: inline-flex;
	align-items: center;
	justify-content: center;
}
.nw-format-bar button:hover, .nw-format-bar button:focus-visible {
	background: var(--color-background-hover);
}
</style>
