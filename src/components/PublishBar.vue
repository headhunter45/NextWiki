<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-changes-publish">
		<NcTextField v-model="message" :label="t('nextwiki', 'What changed (optional)')" @keydown.enter.prevent="publish" />
		<NcButton variant="primary" :disabled="!count || busy" @click="publish">
			{{ n('nextwiki', 'Publish {count} change', 'Publish {count} changes', count, { count }) }}
		</NcButton>
	</div>
</template>

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ref } from 'vue'

// The message lives here, so typing redraws this bar and not the list.
const props = defineProps<{ count: number, busy: boolean }>()
const emit = defineEmits<{ publish: [message: string] }>()

const message = ref('')

function publish() {
	if (!props.count || props.busy) {
		return
	}
	emit('publish', message.value)
}

defineExpose({ clear: () => { message.value = '' } })
</script>
