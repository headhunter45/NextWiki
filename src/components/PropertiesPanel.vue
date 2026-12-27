<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-properties" :class="{ 'is-open': propertiesOpen }">
		<h3>
			<button type="button"
				class="nw-collapse-toggle"
				:aria-expanded="propertiesOpen ? 'true' : 'false'"
				@click="propertiesOpen = !propertiesOpen">
				<ChevronRightIcon :size="20" class="nw-collapse-chevron" />
				{{ t('nextwiki', 'Properties') }}
				<span v-if="!propertiesOpen" class="nw-muted nw-collapse-count">{{ Object.keys(properties).length }}</span>
			</button>
		</h3>
		<div class="nw-collapse" :inert="!propertiesOpen">
		<dl>
			<template v-for="(value, key) in properties" :key="key">
				<dt>{{ key }}</dt>
				<dd>
					<template v-if="Array.isArray(value)">
						<span v-for="(item, i) in value" :key="i" class="nw-chip">{{ format(item) }}</span>
					</template>
					<input v-else-if="typeof value === 'boolean'" type="checkbox" :checked="value" disabled>
					<template v-else>
						{{ format(value) }}
					</template>
				</dd>
			</template>
		</dl>
		</div>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import { propertiesOpen } from '../composables/layoutPrefs.ts'

defineProps<{ properties: Record<string, unknown> }>()

function format(value: unknown): string {
	if (value === null || value === undefined) {
		return ''
	}
	if (value instanceof Date) {
		return value.toISOString().slice(0, 10)
	}
	if (typeof value === 'object') {
		return JSON.stringify(value)
	}
	return String(value).replace(/^\[\[(.*)\]\]$/, '$1')
}
</script>
