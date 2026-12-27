<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcButton
		variant="tertiary"
		class="nw-side-toggle"
		:aria-label="sideColumnOpen ? t('nextwiki', 'Close side column') : t('nextwiki', 'Open side column')"
		:title="sideColumnOpen ? t('nextwiki', 'Close side column') : t('nextwiki', 'Open side column')"
		:aria-expanded="sideColumnOpen ? 'true' : 'false'"
		@click="sideColumnOpen = !sideColumnOpen">
		<template #icon>
			<DockRightIcon :size="20" />
		</template>
	</NcButton>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import DockRightIcon from 'vue-material-design-icons/DockRight.vue'
import { sideColumnOpen } from '../composables/layoutPrefs.ts'
</script>
