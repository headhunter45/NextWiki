<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog :name="trashbin ? t('nextwiki', 'Move this page to the trash?') : t('nextwiki', 'Delete this page?')" :open="true" @update:open="!$event && emit('close')">
		<p v-if="trashbin">
			{{ t('nextwiki', '“{title}” moves to the Nextcloud trash, where you can restore it.', { title }) }}
		</p>
		<p v-else>
			{{ t('nextwiki', '“{title}” is deleted for good, because the Nextcloud trash is turned off.', { title }) }}
		</p>
		<p v-if="published">
			{{ t('nextwiki', 'Readers keep seeing the published page until you publish the deletion.') }}
		</p>
		<NcNoteCard v-if="error" type="error" :text="error" />
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('nextwiki', 'Cancel') }}
			</NcButton>
			<NcButton variant="error" :disabled="busy" @click="trash">
				{{ trashbin ? t('nextwiki', 'Move to trash') : t('nextwiki', 'Delete') }}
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
import { ref } from 'vue'
import { api } from '../api.ts'

const props = defineProps<{ wikiId: number, path: string, title: string, published: boolean, trashbin: boolean }>()
const emit = defineEmits<{ close: [], trashed: [published: boolean] }>()

const busy = ref(false)
const error = ref<string | null>(null)

async function trash() {
	busy.value = true
	error.value = null
	try {
		const result = await api.trashPage(props.wikiId, props.path)
		showSuccess(result.inTrash ? t('nextwiki', 'Moved to the trash') : t('nextwiki', 'Page deleted'))
		emit('trashed', result.published)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>
