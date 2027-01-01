<!--
  - SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- Stays at the top right of the content while it scrolls, like the navigation's toggle on the left. -->
	<div v-if="sidebarView" class="nw-sidebar-toggle-bar">
		<NcButton
			class="nw-sidebar-toggle"
			aria-controls="app-sidebar-vue"
			:aria-expanded="sidebarOpen ? 'true' : 'false'"
			:aria-label="title"
			:title="title"
			variant="tertiary"
			@click="sidebarOpen = !sidebarOpen">
			<template #icon>
				<DockRightIcon :size="20" class="nw-sidebar-toggle__icon" />
			</template>
		</NcButton>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import { computed } from 'vue'
import DockRightIcon from 'vue-material-design-icons/DockRight.vue'
import { sidebarOpen, sidebarView } from '../sidebar.ts'

const title = computed(() => (sidebarOpen.value ? t('nextwiki', 'Close sidebar') : t('nextwiki', 'Open sidebar')))
</script>
