<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcAppSidebar
		v-if="view"
		v-model:open="sidebarOpen"
		v-model:active="active"
		class="nw-sidebar"
		:name="view.title"
		:subname="view.subtitle ?? ''"
		:toggle-attrs="{ title: t('nextwiki', 'Open sidebar') }">
		<NcAppSidebarTab id="nw-page" :name="t('nextwiki', 'Page')" :order="0">
			<template #icon>
				<InformationOutlineIcon :size="20" />
			</template>
			<div class="nw-sidebar-tab">
				<PluginPanel
					v-for="panel in sectionPanels"
					:key="panel.id + view.page.mode"
					:panel="panel"
					:page="view.page"
					:helpers="view.helpers" />
				<PropertiesPanel v-if="view.properties && Object.keys(view.properties).length" :properties="view.properties" />
				<nav v-if="view.headings && view.headings.length > 1" class="nw-toc">
					<h3>{{ t('nextwiki', 'On this page') }}</h3>
					<ul>
						<li v-for="h in view.headings" :key="h.id" :style="{ paddingInlineStart: `${(h.depth - minDepth) * 12}px` }">
							<a :href="`#${h.id}`">{{ h.text }}</a>
						</li>
					</ul>
				</nav>
				<div v-if="view.links?.length" class="nw-backlinks">
					<h3>{{ t('nextwiki', 'Linked from') }}</h3>
					<ul>
						<li v-for="page in view.links" :key="page.id">
							<RouterLink :to="{ name: 'page', params: { wikiId: view.page.wikiId, path: page.path } }">
								{{ page.title }}
							</RouterLink>
						</li>
					</ul>
				</div>
				<p v-if="pageTabEmpty" class="nw-muted">
					{{ t('nextwiki', 'This page has no properties, headings or links to it yet.') }}
				</p>
			</div>
		</NcAppSidebarTab>
		<NcAppSidebarTab
			v-for="panel in tabs"
			:id="`nw-plugin-${panel.id}`"
			:key="panel.id"
			:name="panel.title"
			:order="panel.order ?? 10">
			<template #icon>
				<NcIconSvgWrapper v-if="panel.icon" :svg="panel.icon" :size="20" />
				<PuzzleOutlineIcon v-else :size="20" />
			</template>
			<div class="nw-sidebar-tab">
				<PluginPanel
					:key="panel.id + view.page.mode"
					:panel="{ ...panel, title: '' }"
					:page="view.page"
					:helpers="view.helpers" />
			</div>
		</NcAppSidebarTab>
	</NcAppSidebar>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { computed, watch } from 'vue'
import InformationOutlineIcon from 'vue-material-design-icons/InformationOutline.vue'
import PuzzleOutlineIcon from 'vue-material-design-icons/PuzzleOutline.vue'
import { pagePanels, sidebarOpen, sidebarTab, sidebarView, tabPanels } from '../sidebar.ts'
import PluginPanel from './PluginPanel.vue'
import PropertiesPanel from './PropertiesPanel.vue'

const view = sidebarView
const active = sidebarTab

const tabs = computed(() => tabPanels(view.value?.panels ?? []))
const sectionPanels = computed(() => pagePanels(view.value?.panels ?? []))
const minDepth = computed(() => Math.min(...(view.value?.headings ?? []).map((h) => h.depth)))
const pageTabEmpty = computed(() => {
	const v = view.value
	return !!v && !sectionPanels.value.length && !Object.keys(v.properties ?? {}).length
		&& (v.headings?.length ?? 0) < 2 && !v.links?.length
})

// Keep the chosen tab while it exists; fall back to the Page tab when a
// plugin tab goes away (another page, or the plugin's `when` says no).
watch(tabs, (list) => {
	if (active.value !== 'nw-page' && !list.some((panel) => `nw-plugin-${panel.id}` === active.value)) {
		active.value = 'nw-page'
	}
})
</script>
