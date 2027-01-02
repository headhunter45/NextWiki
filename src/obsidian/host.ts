/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Runs Obsidian community plugins in the wiki. The server wraps each one's
 * main.js at install time so that, instead of running at once, it hands its
 * module to `window.NextWikiObsidian.start` with a `require` that answers
 * `obsidian` with the stand-in in api.ts. Nothing here uses eval: the
 * wrapped file is an ordinary script that the page's security policy allows.
 */

import * as cmState from '@codemirror/state'
import * as cmView from '@codemirror/view'
import { api } from '../api.ts'
import { currentPage, register } from '../plugins.ts'
import { parseProperties } from '../render/frontmatter.ts'
import { state } from '../store.ts'
import * as obsidian from './api.ts'
import { installDomHelpers } from './dom.ts'

export interface ObsidianHost {
	require(name: string): unknown
	start(manifest: obsidian.PluginManifest, exported: unknown): void
}

declare global {
	interface Window {
		NextWikiObsidian?: ObsidianHost
	}
}

const wiki: obsidian.WikiFiles = {
	files: () => state.current?.files ?? [],
	async read(path) {
		const id = state.current?.wiki.id
		if (id === undefined) {
			return null
		}
		const page = currentPage()
		if (/\.md$/i.test(path)) {
			return page ? page.helpers.loadNote(path) : api.content(id, path, 'working').catch(() => null)
		}
		return api.fileText(id, path).catch(() => null)
	},
	frontmatter(path) {
		const page = state.current?.pages.find((p) => p.path === path)
		return page ? parseProperties(page.frontmatter).properties : undefined
	},
	activePath: () => currentPage()?.path ?? null,
}

const app = new obsidian.App(wiki, (path) => {
	const id = state.current?.wiki.id
	return id === undefined ? '' : api.fileUrl(id, path)
})

obsidian.MarkdownRenderer.renderer = async (markdown) => {
	const page = currentPage()
	return page ? page.helpers.renderMarkdown(markdown) : ''
}

const modules: Record<string, unknown> = {
	'obsidian': obsidian,
	'@codemirror/state': cmState,
	'@codemirror/view': cmView,
}

export const started: Array<{ id: string, plugin: obsidian.Plugin }> = []

export function installObsidianHost(): void {
	if (window.NextWikiObsidian) {
		return
	}
	installDomHelpers()
	window.NextWikiObsidian = {
		require(name) {
			if (name in modules) {
				return modules[name]
			}
			throw new Error(`NextWiki can't give Obsidian plugins the module "${name}"`)
		},
		start(manifest, exported) {
			const exports = exported as { default?: unknown } | undefined
			const PluginClass = (exports?.default ?? exports) as (new (app: obsidian.App, manifest: obsidian.PluginManifest) => obsidian.Plugin) | undefined
			if (typeof PluginClass !== 'function') {
				console.warn(`NextWiki: ${manifest.id} doesn't look like an Obsidian plugin`)
				return
			}
			try {
				const plugin = new PluginClass(app, manifest)
				plugin.load()
				started.push({ id: manifest.id, plugin })
				// Shows the plugin as running in the wiki settings.
				register({ id: manifest.id })
			} catch (e) {
				console.warn(`NextWiki: the Obsidian plugin ${manifest.id} failed to start`, e)
			}
		},
	}
}
