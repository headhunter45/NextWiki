/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

interface InstalledPlugin {
	id: string
	name: string
	version: string
	integrity: string
	script: string
	style: string | null
}

/**
 * Loads the plugins the admin installed with occ. Each script is checked
 * against the hash recorded at install time (subresource integrity), so the
 * browser refuses a file that changed on the server. Gives up after a few
 * seconds so a broken plugin can't keep the wiki from opening.
 */
export async function loadPlugins(timeoutMs = 4000): Promise<void> {
	let plugins: InstalledPlugin[] = []
	try {
		const response = await axios.get<{ plugins: InstalledPlugin[] }>(generateUrl('/apps/nextwiki/api/plugins'))
		plugins = response.data.plugins
	} catch (e) {
		console.warn('NextWiki: could not list plugins', e)
		return
	}
	const loads = plugins.map((plugin) => {
		if (plugin.style) {
			const link = document.createElement('link')
			link.rel = 'stylesheet'
			link.href = plugin.style
			link.dataset.nextwikiPlugin = plugin.id
			document.head.appendChild(link)
		}
		return new Promise<void>((resolve) => {
			const script = document.createElement('script')
			script.src = plugin.script
			script.integrity = plugin.integrity
			script.crossOrigin = 'use-credentials'
			script.async = false
			script.dataset.nextwikiPlugin = plugin.id
			script.onload = () => resolve()
			script.onerror = () => {
				console.warn(`NextWiki: plugin ${plugin.id} failed to load`)
				resolve()
			}
			document.head.appendChild(script)
		})
	})
	await Promise.race([Promise.all(loads), new Promise((resolve) => setTimeout(resolve, timeoutMs))])
}
