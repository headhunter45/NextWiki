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

			<!-- Cards use Obsidian's class names, so plugins written for Obsidian's cards view find the same markup. -->
			<div v-if="result.viewType === 'cards'" class="bases-cards-container nw-base-cards">
				<template v-for="(group, gi) in result.groups" :key="gi">
					<div v-if="group.key" class="bases-cards-group-heading">
						{{ group.key.text || t('nextwiki', '(empty)') }}
					</div>
					<div v-for="row in group.rows" :key="row.path" class="bases-cards-item" :data-path="row.path">
						<div v-if="imageUrl(row)" class="bases-cards-cover">
							<img :src="imageUrl(row)!" alt="" loading="lazy">
						</div>
						<div class="bases-cards-content">
							<template v-for="(column, ci) in result.columns" :key="column.id">
								<div v-if="ci === 0" class="bases-cards-title">
									<a v-if="rowLink(row)" :href="rowLink(row)!">{{ row.cells[column.id]?.text || rowName(row.path) }}</a>
									<span v-else>{{ row.cells[column.id]?.text }}</span>
								</div>
								<div v-else-if="!isImageColumn(column.id)" class="bases-cards-property" :data-property="column.id">
									<div class="bases-cards-label">
										{{ column.label }}
									</div>
									<div class="bases-cards-line">
										<BaseCell :cell="row.cells[column.id]" :link="hrefFor" />
									</div>
								</div>
							</template>
							<div v-if="actionsFor(row).length" class="nw-card-actions">
								<button v-for="action in actionsFor(row)" :key="action.id" type="button" @click="run(action, row)">
									{{ action.label }}
								</button>
							</div>
						</div>
					</div>
				</template>
			</div>

			<!-- List: one item per row, its first property as the link and the rest after it. -->
			<div v-else-if="result.viewType === 'list'" class="nw-base-list">
				<template v-for="(group, gi) in result.groups" :key="gi">
					<div v-if="group.key" class="nw-base-list-heading">
						{{ group.key.text || t('nextwiki', '(empty)') }}
					</div>
					<component :is="result.view.markers === 'number' ? 'ol' : 'ul'" :class="{ 'nw-base-list--plain': result.view.markers === 'none' }">
						<li v-for="row in group.rows" :key="row.path" :data-path="row.path">
							<template v-for="(column, ci) in listColumns" :key="column.id">
								<template v-if="ci === 0">
									<a v-if="rowLink(row)" :href="rowLink(row)!" class="nw-base-list-title">{{ row.cells[column.id]?.text || rowName(row.path) }}</a>
									<span v-else class="nw-base-list-title">{{ row.cells[column.id]?.text }}</span>
								</template>
								<template v-else-if="!result.view.indentProperties && row.cells[column.id]?.text">
									<span class="nw-muted">{{ result.view.separator ?? ' · ' }}</span>
									<BaseCell :cell="row.cells[column.id]" :link="hrefFor" />
								</template>
							</template>
							<ul v-if="result.view.indentProperties && listColumns.length > 1" class="nw-base-list-properties">
								<template v-for="column in listColumns.slice(1)" :key="column.id">
									<li v-if="row.cells[column.id]?.text">
										<span class="nw-muted">{{ column.label }}:</span>
										<BaseCell :cell="row.cells[column.id]" :link="hrefFor" />
									</li>
								</template>
							</ul>
							<span v-if="actionsFor(row).length" class="nw-card-actions nw-base-list-actions">
								<button v-for="action in actionsFor(row)" :key="action.id" type="button" @click="run(action, row)">
									{{ action.label }}
								</button>
							</span>
						</li>
					</component>
				</template>
			</div>

			<div v-else class="nw-base-scroll">
				<table>
					<thead>
						<tr>
							<th v-for="column in result.columns" :key="column.id">
								{{ column.label }}
							</th>
							<th v-if="hasActions" />
						</tr>
					</thead>
					<tbody v-for="(group, gi) in result.groups" :key="gi">
						<tr v-if="group.key" class="nw-base-group">
							<th :colspan="result.columns.length + (hasActions ? 1 : 0)">
								{{ group.key.text || t('nextwiki', '(empty)') }}
							</th>
						</tr>
						<tr v-for="row in group.rows" :key="row.path">
							<td v-for="(column, ci) in result.columns" :key="column.id">
								<a v-if="(ci === 0 && column.id === 'file.name' || column.id === 'file.basename') && rowLink(row)" :href="rowLink(row)!">{{ row.cells[column.id].text }}</a>
								<BaseCell v-else :cell="row.cells[column.id]" :link="hrefFor" />
							</td>
							<td v-if="hasActions" class="nw-row-actions">
								<button v-for="action in actionsFor(row)" :key="action.id" type="button" @click="run(action, row)">
									{{ action.label }}
								</button>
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
import { showError } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { computed, onMounted, ref, shallowRef } from 'vue'
import { type BaseRow, type BaseSpec, type ResultRow, evaluateBase, parseBase } from '../render/bases/engine.ts'
import { type DataRecord, parseSource, recordColumns, recordsToRows } from '../render/bases/data.ts'
import { type CardAction, type CardRow, type PluginHelpers, cardActions } from '../plugins.ts'
import BaseCell from './BaseCell.vue'

const props = defineProps<{
	/** Inline base YAML (```base blocks). */
	source?: string
	/** Path of a .base file. */
	path?: string
	view?: string
	thisPath?: string
	rows: () => BaseRow[]
	loadBase?: (path: string) => Promise<string>
	loadData?: (path: string, pointer: string) => Promise<DataRecord[]>
	link: (path: string) => string
	/** URL of an attachment, for card images. */
	fileUrl?: (path: string) => string | null
	helpers?: PluginHelpers
}>()

const spec = ref<BaseSpec | null>(null)
const dataRows = shallowRef<BaseRow[] | null>(null)
const dataColumns = ref<string[]>([])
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
		const parsed = parseBase(source ?? '')
		const data = parseSource(parsed.source)
		if (data) {
			if (!props.loadData) {
				throw new Error(t('nextwiki', 'Data files cannot be shown here.'))
			}
			const records = await props.loadData(data.file, data.pointer)
			dataRows.value = recordsToRows(data.file, records)
			dataColumns.value = recordColumns(records)
		}
		spec.value = parsed
	} catch (e) {
		error.value = t('nextwiki', 'Could not read the base: {error}', { error: e instanceof Error ? e.message : String(e) })
	}
})

const result = computed(() => {
	if (!spec.value) {
		return null
	}
	return evaluateBase(spec.value, dataRows.value ?? props.rows(), {
		view: selectedView.value,
		thisPath: props.thisPath,
		defaultOrder: dataRows.value ? dataColumns.value : undefined,
	})
})

const SAFE_URL = /^(https?|mailto|obsidian):/i

/** Notes link into the wiki; URLs (including obsidian:// actions) stay as they are. */
function hrefFor(target: string): string {
	if (/^[a-z][\w+.-]*:/i.test(target)) {
		return SAFE_URL.test(target) ? target : '#'
	}
	return props.link(target)
}

function rowLink(row: ResultRow): string | null {
	return /#\d+$/.test(row.path) && !/\.md#/i.test(row.path) ? null : props.link(row.path)
}

function rowName(path: string): string {
	return path.replace(/^.*\//, '').replace(/\.md$/i, '')
}

function isImageColumn(id: string): boolean {
	const image = result.value?.view.image
	return !!image && (id === image || id === `note.${image}`)
}

function imageUrl(row: ResultRow): string | null {
	const image = result.value?.view.image
	if (!image || !props.fileUrl) {
		return null
	}
	const raw = row.cells[image]?.value ?? row.cells[`note.${image}`]?.value ?? (props.rows().find((r) => r.path === row.path)?.properties[image.replace(/^note\./, '')])
	const text = typeof raw === 'string' ? raw : (raw && typeof raw === 'object' && 'path' in raw ? String((raw as { path: string }).path) : '')
	const target = text.replace(/^!?\[\[|\]\]$/g, '').split('|')[0]
	if (!target) {
		return null
	}
	if (/^https?:\/\//i.test(target)) {
		return target
	}
	return props.fileUrl(target)
}

function cardRow(row: ResultRow): CardRow {
	const values: Record<string, unknown> = {}
	for (const [id, cell] of Object.entries(row.cells)) {
		values[id] = cell.value
	}
	const source = (dataRows.value ?? props.rows()).find((r) => r.path === row.path)
	return { path: row.path, values: { ...(source?.properties ?? {}), ...values } }
}

function actionsFor(row: ResultRow): CardAction[] {
	return props.helpers ? cardActions(cardRow(row)) : []
}

/** Columns shown in the list view: all but a cards image column. */
const listColumns = computed(() => (result.value?.columns ?? []).filter((c) => !isImageColumn(c.id)))
const hasActions = computed(() => !!props.helpers && (result.value?.groups ?? []).some((g) => g.rows.some((r) => actionsFor(r).length > 0)))

async function run(action: CardAction, row: ResultRow) {
	if (!props.helpers) {
		return
	}
	try {
		await action.run(cardRow(row), props.helpers)
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	}
}
</script>
