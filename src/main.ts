/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { generateUrl } from '@nextcloud/router'
import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import { loadPlugins } from './pluginLoader.ts'
import { exposePluginApi } from './plugins.ts'
import ChangesView from './views/ChangesView.vue'
import HomeView from './views/HomeView.vue'
import PageView from './views/PageView.vue'
import WikiView from './views/WikiView.vue'
import './styles/content.css'
import './styles/app.css'

const router = createRouter({
	history: createWebHistory(generateUrl('/apps/nextwiki/')),
	routes: [
		{ path: '/', name: 'home', component: HomeView },
		{ path: '/w/:wikiId(\\d+)', name: 'wiki', component: WikiView, props: (route) => ({ wikiId: Number(route.params.wikiId) }) },
		{ path: '/changes/:wikiId(\\d+)', name: 'changes', component: ChangesView, props: (route) => ({ wikiId: Number(route.params.wikiId) }) },
		{
			path: '/w/:wikiId(\\d+)/:path(.*)',
			name: 'page',
			component: PageView,
			props: (route) => ({ wikiId: Number(route.params.wikiId), path: String(route.params.path) }),
		},
	],
	scrollBehavior(to) {
		if (to.hash) {
			return { el: to.hash, behavior: 'smooth' }
		}
		return { top: 0 }
	},
})

exposePluginApi()
console.info(`NextWiki ${__NEXTWIKI_BUILD__}`)
loadPlugins().finally(() => createApp(App).use(router).mount('#nextwiki'))
