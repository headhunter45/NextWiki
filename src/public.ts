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

const config = loadState<{ kind?: 's' | 'l', slug: string, title: string, path: string, locked?: boolean }>('nextwiki', 'public')
const kind = config.kind ?? 's'

const router = createRouter({
	history: createWebHistory(generateUrl(`/apps/nextwiki/${kind}/${config.slug}/`)),
	routes: [
		{ path: '/:path(.*)', name: 'public-page', component: PublicPage, props: (route) => ({ path: String(route.params.path ?? '') }) },
	],
	scrollBehavior(to) {
		return to.hash ? { el: to.hash, behavior: 'smooth' } : { top: 0 }
	},
})

createApp(PublicApp, { slug: config.slug, title: config.title, kind, locked: config.locked ?? false }).use(router).mount('#nextwiki-public')
