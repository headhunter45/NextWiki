<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog :name="t('nextwiki', 'Publish this page')" :open="true" @update:open="!$event && emit('close')">
		<p>{{ t('nextwiki', 'Readers will see the current saved version. You can describe what changed.') }}</p>
		<NcTextField v-model="message" :label="t('nextwiki', 'What changed (optional)')" @keydown.enter.prevent="publish" />
		<NcNoteCard v-if="error" type="error" :text="error" />
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('nextwiki', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="busy" @click="publish">
				{{ t('nextwiki', 'Publish') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ref } from 'vue'
import { api } from '../api.ts'
import { updatePage } from '../store.ts'

const props = defineProps<{ wikiId: number, path: string, revisionId?: number }>()
const emit = defineEmits<{ close: [], published: [] }>()

const message = ref('')
const busy = ref(false)
const error = ref<string | null>(null)

async function publish() {
	busy.value = true
	error.value = null
	try {
		const result = await api.publish(props.wikiId, props.path, message.value.trim() || undefined, props.revisionId)
		updatePage(result.page)
		showSuccess(result.public ? t('nextwiki', 'Published, including on the public site') : t('nextwiki', 'Published'))
		emit('published')
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>
