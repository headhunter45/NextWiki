<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-base-view">
		<div v-if="error" class="nw-base-error">
			{{ error }}
		</div>
		<template v-else-if="result">
			<div class="nw-base-header">
				<select v-if="result.views.length > 1" v-model="selectedView" :aria-label="t('nextwiki', 'View')">
					<option v-for="name in result.views" :key="name" :value="name">
						{{ name }}
					</option>
				</select>
				<span v-else class="nw-base-title">{{ result.views[0] }}</span>
				<span class="nw-muted">{{ n('nextwiki', '{count} result', '{count} results', result.total, { count: result.total }) }}</span>
				<span v-if="!result.supportedType" class="nw-muted">
					{{ t('nextwiki', '{type} views are shown as a table here; open the base in Obsidian for the full view.', { type: result.viewType }) }}
				</span>
			</div>
			<div class="nw-base-scroll">
				<table>
					<thead>
						<tr>
							<th v-for="column in result.columns" :key="column.id">
								{{ column.label }}
							</th>
						</tr>
					</thead>
					<tbody v-for="(group, gi) in result.groups" :key="gi">
						<tr v-if="group.key" class="nw-base-group">
							<th :colspan="result.columns.length">
								{{ group.key.text || t('nextwiki', '(empty)') }}
							</th>
						</tr>
						<tr v-for="row in group.rows" :key="row.path">
							<td v-for="(column, ci) in result.columns" :key="column.id">
								<span v-if="row.cells[column.id]?.error" class="nw-base-cell-error" :title="row.cells[column.id].error">!</span>
								<a v-else-if="ci === 0 && column.id === 'file.name' || column.id === 'file.basename'" :href="link(row.path)">{{ row.cells[column.id].text }}</a>
								<a v-else-if="row.cells[column.id]?.link" :href="link(row.cells[column.id].link!)">{{ row.cells[column.id].text }}</a>
								<input v-else-if="typeof row.cells[column.id]?.value === 'boolean'" type="checkbox" :checked="row.cells[column.id].value as boolean" disabled>
								<template v-else>
									{{ row.cells[column.id]?.text }}
								</template>
							</td>
						</tr>
					</tbody>
					<tfoot v-if="Object.keys(result.summaries).length">
						<tr>
							<td v-for="column in result.columns" :key="column.id">
								<template v-if="result.summaries[column.id]">
									{{ result.summaries[column.id].error ?? result.summaries[column.id].text }}
								</template>
							</td>
						</tr>
					</tfoot>
				</table>
			</div>
			<details v-if="result.errors.length" class="nw-base-errors">
				<summary>{{ n('nextwiki', '{count} problem in this base', '{count} problems in this base', result.errors.length, { count: result.errors.length }) }}</summary>
				<ul>
					<li v-for="e in result.errors" :key="e">
						{{ e }}
					</li>
				</ul>
			</details>
		</template>
	</div>
</template>

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import { computed, onMounted, ref } from 'vue'
import { type BaseRow, type BaseSpec, evaluateBase, parseBase } from '../render/bases/engine.ts'

const props = defineProps<{
	/** Inline base YAML (```base blocks). */
	source?: string
	/** Path of a .base file. */
	path?: string
	view?: string
	thisPath?: string
	rows: () => BaseRow[]
	loadBase?: (path: string) => Promise<string>
	link: (path: string) => string
}>()

const spec = ref<BaseSpec | null>(null)
const error = ref<string | null>(null)
const selectedView = ref<string | undefined>(props.view || undefined)

onMounted(async () => {
	try {
		let source = props.source
		if (source === undefined && props.path) {
			if (!props.loadBase) {
				throw new Error(t('nextwiki', 'This base cannot be shown here.'))
			}
			source = await props.loadBase(props.path)
		}
		spec.value = parseBase(source ?? '')
	} catch (e) {
		error.value = t('nextwiki', 'Could not read the base: {error}', { error: e instanceof Error ? e.message : String(e) })
	}
})

const result = computed(() => {
	if (!spec.value) {
		return null
	}
	return evaluateBase(spec.value, props.rows(), { view: selectedView.value, thisPath: props.thisPath })
})
</script>
