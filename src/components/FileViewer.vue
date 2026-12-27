<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-file-viewer">
		<header class="nw-page-header">
			<h1>{{ name }}</h1>
			<a class="button" :href="url" :download="name">{{ t('nextwiki', 'Download') }}</a>
		</header>
		<img v-if="kind === 'image'" :src="url" :alt="name" class="nw-file-image">
		<audio v-else-if="kind === 'audio'" :src="url" controls />
		<video v-else-if="kind === 'video'" :src="url" controls />
		<iframe v-else-if="kind === 'pdf'" :src="url" class="nw-file-pdf" :title="name" />
		<template v-else-if="kind === 'json' || kind === 'csv'">
			<NcNoteCard v-if="error" type="error" :text="error" />
			<div v-else-if="rows" class="nw-base-scroll">
				<p class="nw-muted">
					{{ n('nextwiki', '{count} row', '{count} rows', rows.length, { count: rows.length }) }}
				</p>
				<table>
					<thead>
						<tr>
							<th v-for="column in columns" :key="column" @click="sortBy(column)">
								{{ column }}<span v-if="sort.column === column">{{ sort.desc ? ' ▼' : ' ▲' }}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(row, i) in sortedRows" :key="i">
							<td v-for="column in columns" :key="column">
								{{ show(row[column]) }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<JsonTree v-else-if="json !== undefined" :value="json" :name="name" :open="true" />
		</template>
		<p v-else class="nw-muted">
			{{ t('nextwiki', 'This file type can\'t be shown here yet. Download it to open it.') }}
		</p>
	</div>
</template>

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { computed, reactive, ref, watch } from 'vue'
import { api } from '../api.ts'
import { type DataRecord, parseDataFile, recordColumns } from '../render/bases/data.ts'
import JsonTree from './JsonTree.vue'

const props = defineProps<{ wikiId: number, path: string }>()

const name = computed(() => props.path.replace(/^.*\//, ''))
const url = computed(() => api.fileUrl(props.wikiId, props.path))
const kind = computed(() => {
	const ext = props.path.replace(/^.*\./, '').toLowerCase()
	if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'bmp'].includes(ext)) return 'image'
	if (['mp3', 'ogg', 'oga', 'wav', 'flac', 'm4a', 'opus', 'aac'].includes(ext)) return 'audio'
	if (['mp4', 'webm', 'ogv', 'mov'].includes(ext)) return 'video'
	if (ext === 'pdf') return 'pdf'
	if (ext === 'json') return 'json'
	if (ext === 'csv') return 'csv'
	return 'other'
})

const rows = ref<DataRecord[] | null>(null)
const json = ref<unknown>(undefined)
const error = ref<string | null>(null)
const columns = computed(() => recordColumns(rows.value ?? []))
const sort = reactive<{ column: string | null, desc: boolean }>({ column: null, desc: false })

const sortedRows = computed(() => {
	const list = [...(rows.value ?? [])]
	const column = sort.column
	if (column) {
		list.sort((a, b) => {
			const x = a[column]
			const y = b[column]
			const c = typeof x === 'number' && typeof y === 'number' ? x - y : String(x ?? '').localeCompare(String(y ?? ''), undefined, { numeric: true })
			return sort.desc ? -c : c
		})
	}
	return list
})

function sortBy(column: string) {
	sort.desc = sort.column === column ? !sort.desc : false
	sort.column = column
}

function show(value: unknown): string {
	if (value === null || value === undefined) return ''
	return typeof value === 'object' ? JSON.stringify(value) : String(value)
}

async function load() {
	rows.value = null
	json.value = undefined
	error.value = null
	if (kind.value !== 'json' && kind.value !== 'csv') {
		return
	}
	try {
		const text = await api.fileText(props.wikiId, props.path)
		if (kind.value === 'csv') {
			rows.value = parseDataFile(props.path, text)
			return
		}
		const parsed = JSON.parse(text)
		// A list of objects reads best as a table; anything else as a tree.
		if (Array.isArray(parsed) && parsed.length && parsed.every((item) => item && typeof item === 'object' && !Array.isArray(item))) {
			rows.value = parsed as DataRecord[]
		} else {
			json.value = parsed
		}
	} catch (e) {
		error.value = t('nextwiki', 'Could not read {name}: {error}', { name: name.value, error: e instanceof Error ? e.message : String(e) })
	}
}

watch(() => props.path, load, { immediate: true })
</script>
