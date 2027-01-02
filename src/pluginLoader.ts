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
	/** `obsidian` for community plugins that run through the compatibility layer. */
	kind?: 'wiki' | 'obsidian'
}

export type PluginLoadState = 'loaded' | 'failed' | 'slow'

export interface PluginLoadReport {
	id: string
	name: string
	version: string
	state: PluginLoadState
	/** Whether the script called window.NextWiki.register. */
	registered: boolean
	kind: 'wiki' | 'obsidian'
}

const report: PluginLoadReport[] = []
let listFailed = false

/** Whether asking the server for the plugin list failed. */
export function pluginListFailed(): boolean {
	return listFailed
}

/** What happened to each installed plugin, for the wiki settings. */
export function pluginLoadReport(): PluginLoadReport[] {
	return report.map((entry) => ({ ...entry, registered: entry.registered || registeredIds().has(entry.id) }))
}

function registeredIds(): Set<string> {
	return new Set((window.NextWiki?.registeredPlugins?.() ?? []))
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
		listFailed = true
		console.warn('NextWiki: could not list plugins', e)
		return
	}
	if (plugins.some((p) => p.kind === 'obsidian')) {
		// Loaded only when needed: it adds Obsidian's DOM helpers to the page.
		try {
			const { installObsidianHost } = await import('./obsidian/host.ts')
			installObsidianHost()
			await import('./obsidian/obsidian.css')
		} catch (e) {
			console.warn('NextWiki: could not start the Obsidian compatibility layer', e)
		}
	}
	const loads = plugins.map((plugin) => {
		if (plugin.style) {
			const link = document.createElement('link')
			link.rel = 'stylesheet'
			link.href = plugin.style
			link.dataset.nextwikiPlugin = plugin.id
			document.head.appendChild(link)
		}
		const entry: PluginLoadReport = { id: plugin.id, name: plugin.name, version: plugin.version, state: 'slow', registered: false, kind: plugin.kind ?? 'wiki' }
		report.push(entry)
		return new Promise<void>((resolve) => {
			const script = document.createElement('script')
			script.src = plugin.script
			script.integrity = plugin.integrity
			script.crossOrigin = 'use-credentials'
			script.async = false
			script.dataset.nextwikiPlugin = plugin.id
			script.onload = () => {
				entry.state = 'loaded'
				resolve()
			}
			script.onerror = () => {
				// The browser refused or couldn't fetch the script: a network error, a
				// changed file (integrity check) or the page's content security policy.
				entry.state = 'failed'
				console.warn(`NextWiki: plugin ${plugin.id} failed to load. The browser console says why.`)
				resolve()
			}
			document.head.appendChild(script)
		})
	})
	await Promise.race([Promise.all(loads), new Promise((resolve) => setTimeout(resolve, timeoutMs))])
}
