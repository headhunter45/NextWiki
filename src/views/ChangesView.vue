<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-page nw-changes">
		<h2>{{ t('nextwiki', 'Changes to publish') }}</h2>
		<p class="nw-muted">
			{{ t('nextwiki', 'Readers see none of these until they are published: edits, new pages, moved pages and deleted pages.') }}
		</p>
		<NcLoadingIcon v-if="loading" :size="32" />
		<NcNoteCard v-else-if="error" type="error" :text="error" />
		<NcEmptyContent v-else-if="!items.length" :name="t('nextwiki', 'Nothing to publish')" :description="t('nextwiki', 'Every page is published as it is now.')" />
		<template v-else>
			<div class="nw-changes-toolbar">
				<NcCheckboxRadioSwitch :model-value="allSelected" :indeterminate="someSelected && !allSelected" @update:model-value="toggleAll">
					{{ n('nextwiki', '{count} change selected', '{count} changes selected', selected.size, { count: selected.size }) }}
				</NcCheckboxRadioSwitch>
			</div>
			<section v-for="group in groups" :key="group.kind" class="nw-changes-group">
				<h3>{{ group.label }} <span class="nw-muted">({{ group.items.length }})</span></h3>
				<ul>
					<li v-for="item in group.items" :key="item.page.id">
						<NcCheckboxRadioSwitch :model-value="selected.has(item.page.id)" @update:model-value="toggle(item.page.id)">
							<span class="nw-change-title">{{ item.page.title }}</span>
						</NcCheckboxRadioSwitch>
						<span class="nw-muted">
							<template v-if="item.change === 'moved'">{{ t('nextwiki', '{from} → {to}', { from: item.page.publishedPath ?? '', to: item.page.path }) }}</template>
							<template v-else>{{ item.page.path }}</template>
						</span>
						<RouterLink v-if="item.change !== 'deleted'" :to="{ name: 'page', params: { wikiId, path: item.page.path } }">
							{{ t('nextwiki', 'Open') }}
						</RouterLink>
					</li>
				</ul>
			</section>
			<div class="nw-changes-publish">
				<NcTextField v-model="message" :label="t('nextwiki', 'What changed (optional)')" />
				<NcButton variant="primary" :disabled="!selected.size || busy" @click="publish">
					{{ n('nextwiki', 'Publish {count} change', 'Publish {count} changes', selected.size, { count: selected.size }) }}
				</NcButton>
			</div>
		</template>
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, reactive, ref, watch } from 'vue'
import { api, type PageInfo, type PendingChange } from '../api.ts'
import { openWiki, refreshPages } from '../store.ts'

const props = defineProps<{ wikiId: number }>()

const items = ref<Array<{ page: PageInfo, change: PendingChange }>>([])
const selected = reactive(new Set<number>())
const loading = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const message = ref('')

const labels: Record<PendingChange, string> = {
	edited: t('nextwiki', 'Edited'),
	new: t('nextwiki', 'Never published'),
	moved: t('nextwiki', 'Moved or renamed'),
	deleted: t('nextwiki', 'Deleted (still published)'),
}

const groups = computed(() => (['edited', 'moved', 'deleted', 'new'] as PendingChange[])
	.map((kind) => ({ kind, label: labels[kind], items: items.value.filter((i) => i.change === kind) }))
	.filter((g) => g.items.length))

const allSelected = computed(() => items.value.length > 0 && selected.size === items.value.length)
const someSelected = computed(() => selected.size > 0)

function toggle(id: number) {
	if (selected.has(id)) {
		selected.delete(id)
	} else {
		selected.add(id)
	}
}

function toggleAll(value: boolean) {
	selected.clear()
	if (value) {
		items.value.forEach((i) => selected.add(i.page.id))
	}
}

async function load() {
	loading.value = true
	error.value = null
	try {
		await openWiki(props.wikiId)
		items.value = await api.pending(props.wikiId)
		selected.clear()
		// Edits, moves and deletions are selected by default; never-published pages are a choice.
		items.value.filter((i) => i.change !== 'new').forEach((i) => selected.add(i.page.id))
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		loading.value = false
	}
}

async function publish() {
	busy.value = true
	try {
		const result = await api.publishMany(props.wikiId, [...selected], message.value || undefined)
		showSuccess(n('nextwiki', 'Published {count} change', 'Published {count} changes', result.published, { count: result.published }))
		message.value = ''
		await refreshPages()
		await load()
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	} finally {
		busy.value = false
	}
}

watch(() => props.wikiId, load, { immediate: true })
</script>
