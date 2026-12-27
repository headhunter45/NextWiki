/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import PublicApp from './PublicApp.vue'
import PublicPage from './views/PublicPage.vue'
import './styles/content.css'
import './styles/public.css'

const config = loadState<{ slug: string, title: string, path: string }>('nextwiki', 'public')

const router = createRouter({
	history: createWebHistory(generateUrl(`/apps/nextwiki/s/${config.slug}/`)),
	routes: [
		{ path: '/:path(.*)', name: 'public-page', component: PublicPage, props: (route) => ({ path: String(route.params.path ?? '') }) },
	],
	scrollBehavior(to) {
		return to.hash ? { el: to.hash, behavior: 'smooth' } : { top: 0 }
	},
})

createApp(PublicApp, { slug: config.slug, title: config.title }).use(router).mount('#nextwiki-public')
