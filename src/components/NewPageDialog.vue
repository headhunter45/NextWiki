<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog :name="t('nextwiki', 'New page')" :open="true" @update:open="!$event && emit('close')">
		<NcTextField
			v-model="path"
			:label="t('nextwiki', 'Page name or path')"
			:helper-text="t('nextwiki', 'Use slashes for folders, for example Engineering/Onboarding.')"
			@keydown.enter.prevent="create" />
		<NcNoteCard v-if="error" type="error" :text="error" />
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('nextwiki', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!path.trim() || busy" @click="create">
				{{ t('nextwiki', 'Create') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api.ts'
import { refreshPages, updatePage } from '../store.ts'

const props = defineProps<{ wikiId: number, initialPath?: string }>()
const emit = defineEmits<{ close: [] }>()
const router = useRouter()

const path = ref(props.initialPath ?? '')
const busy = ref(false)
const error = ref<string | null>(null)

async function create() {
	busy.value = true
	error.value = null
	try {
		const name = path.value.trim().replace(/^.*\//, '').replace(/\.md$/i, '')
		const page = await api.createPage(props.wikiId, path.value.trim(), `# ${name}\n\n`)
		updatePage(page)
		await refreshPages()
		emit('close')
		router.push({ name: 'page', params: { wikiId: props.wikiId, path: page.path }, query: { edit: '1' } })
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>
