<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-properties">
		<h3>{{ t('nextwiki', 'Properties') }}</h3>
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
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'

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
