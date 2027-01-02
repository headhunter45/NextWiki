<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-change-row" :style="depth === undefined ? undefined : { paddingInlineStart: `${12 + depth * 24 + 28}px` }">
		<label class="nw-change-check">
			<input type="checkbox" :checked="checked" @click="emit('toggle', $event.shiftKey)">
			<span class="nw-change-title">{{ item.page.title }}</span>
		</label>
		<span v-if="kind" :class="['nw-change-kind', `nw-change-kind--${item.change}`]">{{ kind }}</span>
		<span v-if="item.source === 'sync' && item.change !== 'deleted'" class="nw-change-outside" :title="t('nextwiki', 'Saved outside the wiki editor, for example in Obsidian or the Files app')">{{ t('nextwiki', 'outside edit') }}</span>
		<span v-if="depth === undefined || item.change === 'moved'" class="nw-muted nw-change-path">
			<template v-if="item.change === 'moved'">{{ t('nextwiki', '{from} → {to}', { from: item.page.publishedPath ?? '', to: item.page.path }) }}</template>
			<template v-else>{{ item.page.path }}</template>
		</span>
		<span v-else class="nw-change-path" />
		<RouterLink v-if="item.change !== 'deleted'" class="nw-change-open" :to="{ name: 'page', params: { wikiId, path: item.page.path } }">
			{{ t('nextwiki', 'Open') }}
		</RouterLink>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import type { ChangeItem } from '../changes.ts'

// Plain props and a native checkbox, so a row redraws only when its own
// checked state changes, even with thousands of rows in the list.
defineProps<{ item: ChangeItem, checked: boolean, wikiId: number, depth?: number, kind?: string }>()
const emit = defineEmits<{ toggle: [range: boolean] }>()
</script>
