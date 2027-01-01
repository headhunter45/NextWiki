<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcContent app-name="nextwiki">
		<NcAppNavigation :aria-label="t('nextwiki', 'Wikis')">
			<template #list>
				<NcAppNavigationItem :name="t('nextwiki', 'All wikis')" :to="{ name: 'home' }" :exact="true">
					<template #icon>
						<BookMultipleIcon :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationCaption v-if="state.wikis.length" :name="t('nextwiki', 'Your wikis')" />
				<NcAppNavigationItem
					v-for="wiki in state.wikis"
					:key="wiki.id"
					:name="wiki.title"
					:to="{ name: 'wiki', params: { wikiId: wiki.id } }"
					:active="currentWikiId === wiki.id"
					:open="currentWikiId === wiki.id"
					:allow-collapse="currentWikiId === wiki.id">
					<template #icon>
						<BookOpenVariantIcon :size="20" />
					</template>
					<template v-if="currentWikiId === wiki.id && state.current" #default>
						<NcAppNavigationItem
							v-if="canEdit"
							:name="pendingLabel"
							:to="{ name: 'changes', params: { wikiId: wiki.id } }">
							<template #icon>
								<PublishIcon :size="20" />
							</template>
						</NcAppNavigationItem>
						<PageTree :wiki-id="wiki.id" :pages="visiblePages()" :home-page="state.current.wiki.homePage" :folder-notes="state.current.wiki.settings?.folderNotes ?? 'beside'" />
					</template>
					<template v-if="currentWikiId === wiki.id" #actions>
						<NcActionButton v-if="canEdit" @click="newPageOpen = true">
							<template #icon>
								<FilePlusIcon :size="20" />
							</template>
							{{ t('nextwiki', 'New page') }}
						</NcActionButton>
						<NcActionButton v-if="canEdit" @click="settingsOpen = true">
							<template #icon>
								<CogIcon :size="20" />
							</template>
							{{ t('nextwiki', 'Wiki settings') }}
						</NcActionButton>
					</template>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<NcAppNavigationSettings :name="t('nextwiki', 'NextWiki settings')">
					<h3 class="nw-nav-settings-heading">
						{{ t('nextwiki', 'Installed plugins') }}
					</h3>
					<PluginStatusList />
					<p v-if="state.current && canEdit">
						<NcButton variant="tertiary" @click="settingsOpen = true">
							{{ t('nextwiki', 'Settings for {wiki}', { wiki: state.current.wiki.title }) }}
						</NcButton>
					</p>
					<p class="nw-muted nw-build">
						{{ t('nextwiki', 'Build {build}', { build: buildStamp }) }}
					</p>
				</NcAppNavigationSettings>
			</template>
		</NcAppNavigation>
		<NcAppContent :class="{ 'nw-has-sidebar': sidebarView, 'nw-sidebar-open': sidebarView && sidebarOpen }">
			<SidebarToggle />
			<IndexProgress />
			<RouterView />
		</NcAppContent>
		<WikiSidebar />
		<NewPageDialog v-if="newPageOpen && state.current" :wiki-id="state.current.wiki.id" @close="newPageOpen = false" />
		<WikiSettings v-if="settingsOpen && state.current" :wiki="state.current.wiki" @close="settingsOpen = false" />
	</NcContent>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationSettings from '@nextcloud/vue/components/NcAppNavigationSettings'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import BookMultipleIcon from 'vue-material-design-icons/BookMultiple.vue'
import BookOpenVariantIcon from 'vue-material-design-icons/BookOpenVariant.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import FilePlusIcon from 'vue-material-design-icons/FilePlus.vue'
import PublishIcon from 'vue-material-design-icons/Publish.vue'
import IndexProgress from './components/IndexProgress.vue'
import NewPageDialog from './components/NewPageDialog.vue'
import PageTree from './components/PageTree.vue'
import PluginStatusList from './components/PluginStatusList.vue'
import SidebarToggle from './components/SidebarToggle.vue'
import WikiSettings from './components/WikiSettings.vue'
import WikiSidebar from './components/WikiSidebar.vue'
import { sidebarOpen, sidebarView } from './sidebar.ts'
import { canEdit, loadWikis, openWiki, state, visiblePages } from './store.ts'

const route = useRoute()
const newPageOpen = ref(false)
const settingsOpen = ref(false)
const buildStamp = __NEXTWIKI_BUILD__

const pendingLabel = computed(() => {
	const count = (state.current?.pages ?? []).filter((p) => p.pendingChange !== null).length
	return count ? t('nextwiki', 'Changes to publish ({count})', { count }) : t('nextwiki', 'Changes to publish')
})

const currentWikiId = computed(() => (route.params.wikiId ? Number(route.params.wikiId) : null))

onMounted(() => {
	loadWikis().catch(() => undefined)
})

watch(currentWikiId, (id) => {
	if (id !== null) {
		openWiki(id).catch(() => undefined)
	}
}, { immediate: true })
</script>
