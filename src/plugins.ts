/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The plugin interface. Plugins are scripts that the Nextcloud admin installs
 * (bundled with the app or added by another app); they are never loaded from
 * a wiki folder. A plugin calls `window.NextWiki.register(...)` once the
 * `nextwiki:ready` event fires, or right away if `window.NextWiki` exists.
 *
 * What a plugin can add:
 * - section renderers that draw whole blocks (directives such as `:::if`),
 * - buttons on Bases cards and table rows,
 * - handlers for `obsidian://<name>?...` links,
 * - CodeMirror extensions for the editor (live preview decorations),
 * - tabs or sections in the right sidebar (for example a state inspector),
 * - headers drawn above a page's content (for example an action bar).
 *
 * The admin installs plugins with `occ nextwiki:plugin:install`; the app
 * loads each one before it starts (see pluginLoader.ts). The types a plugin
 * author needs are in types/nextwiki-plugin.d.ts; keep that file in step
 * with this one.
 *
 * Writes go through `setProperties`, which changes only the touched keys and
 * lands in the working copy until the next publish.
 */

import * as cmState from '@codemirror/state'
import * as cmView from '@codemirror/view'
import { ref } from 'vue'
import { api } from './api.ts'
import { parseDataFile } from './render/bases/data.ts'
import { editorLivePreviewField } from './editor/livePreview.ts'
import { type RenderContext, type SectionPlugin, renderMarkdown } from './render/index.ts'

export { parseProtocolUrl } from './protocolUrl.ts'

export type ViewMode = 'working' | 'published' | 'export'

export interface PageInfo {
	wikiId: number
	path: string
	/** Properties of the version on screen. */
	frontmatter: Record<string, unknown>
	mode: ViewMode
	/** Whether this user may write (editors on the working copy). */
	canWrite: boolean
}

export interface PluginHelpers {
	/** Changes properties of a page; null removes a key. Rejected for readers. */
	setProperties(path: string, patch: Record<string, unknown>, message?: string): Promise<void>
	/** Index data of every page (path, title, frontmatter). */
	pages(): Array<{ path: string, title: string, frontmatter: Record<string, unknown> }>
	/** Markdown of a page in the current view. */
	loadNote(path: string): Promise<string | null>
	/** Text of a script in the wiki folder, only if an editor approved this exact version. */
	loadApprovedScript(path: string): Promise<string | null>
	/** Shows a short message. */
	notify(message: string, type?: 'info' | 'success' | 'error'): void
	/** Asks the page to render again (after state changes). */
	refresh(): void
	/** Renders markdown with the wiki's renderer, as sanitized HTML. */
	renderMarkdown(markdown: string): Promise<string>
	/**
	 * Rows of a CSV or JSON data file in the working copy. `pointer` is the
	 * dotted path to the list inside a JSON file, as in a base's `source:`.
	 */
	readRows(path: string, pointer?: string): Promise<Array<Record<string, unknown>>>
	/** Adds a row to a CSV or JSON data file, keeping the file's format. Rejected for readers. */
	addRow(path: string, row: Record<string, unknown>, options?: { pointer?: string, message?: string }): Promise<void>
	/**
	 * Changes every row whose `match` field has the given value; null clears a
	 * field. Resolves to how many rows changed. Rejected for readers.
	 */
	updateRows(path: string, match: { field: string, value: unknown }, patch: Record<string, unknown>, options?: { pointer?: string, message?: string }): Promise<number>
}

export interface SectionContext extends PageInfo {
	source: string
	lineStart: number
	lineEnd: number
	helpers: PluginHelpers
}

export interface SectionRenderer {
	id: string
	/** Whether the plugin draws this block of markdown. */
	claims(markdown: string): boolean
	/** Draws into the element; returns a cleanup function. */
	mount(el: HTMLElement, ctx: SectionContext): void | (() => void)
	/** Safe to run in the static export (no writes, no private data). */
	exportSafe?: boolean
}

export interface CardRow {
	/** Wiki path of the row's note (or `file.csv#3` for data rows). */
	path: string
	values: Record<string, unknown>
}

export interface CardAction {
	id: string
	label: string
	when?(row: CardRow): boolean
	run(row: CardRow, helpers: PluginHelpers): void | Promise<void>
}

export type ProtocolHandler = (params: Record<string, string>, helpers: PluginHelpers) => void | Promise<void>

/**
 * Something a plugin shows in the right sidebar. By default each panel is a
 * tab of its own, beside NextWiki's Page tab (properties, outline, links).
 */
export interface SidePanel {
	id: string
	/** The tab's name, or the section's heading with placement 'page'. */
	title: string
	/** Whether the panel shows for this page; it shows on every page without it. */
	when?(page: PageInfo): boolean
	/**
	 * Whether the sidebar should open by itself when this page opens, on this
	 * panel's tab. The sidebar starts closed otherwise.
	 */
	autoOpen?(page: PageInfo): boolean
	/** 'tab' (the default) for a tab of its own, 'page' for a section at the top of the Page tab. */
	placement?: 'tab' | 'page'
	/** SVG markup for the tab's icon; a puzzle piece without it. */
	icon?: string
	/** Tabs sort by order, then title. The Page tab is 0 and plugin tabs default to 10. */
	order?: number
	mount(el: HTMLElement, ctx: PageInfo & { helpers: PluginHelpers }): void | (() => void)
}

export interface PageHeader {
	id: string
	/** Whether the header shows for this page (for example by a frontmatter property). */
	when(page: PageInfo): boolean
	mount(el: HTMLElement, ctx: PageInfo & { helpers: PluginHelpers }): void | (() => void)
}

export interface PluginDefinition {
	id: string
	sections?: SectionRenderer[]
	cardActions?: CardAction[]
	protocolHandlers?: Record<string, ProtocolHandler>
	editorExtensions?: Array<cmState.Extension | ((info: PageInfo & { helpers: PluginHelpers }) => cmState.Extension)>
	panels?: SidePanel[]
	pageHeaders?: PageHeader[]
}

const plugins = new Map<string, PluginDefinition>()
const listeners = new Set<() => void>()
/** Bumped on every registration, so views that render with plugins render again when a plugin arrives late. */
const registrations = ref(0)

export function register(plugin: PluginDefinition): void {
	plugins.set(plugin.id, plugin)
	registrations.value++
	for (const listener of listeners) {
		listener()
	}
}

export function onPluginsChanged(listener: () => void): () => void {
	listeners.add(listener)
	return () => listeners.delete(listener)
}

export function allPlugins(): PluginDefinition[] {
	return [...plugins.values()]
}

export function sectionRenderers(mode: ViewMode): SectionRenderer[] {
	void registrations.value
	return allPlugins().flatMap((p) => p.sections ?? []).filter((s) => mode !== 'export' || s.exportSafe)
}

/** For the renderer: which blocks plugins claim. */
export function sectionClaims(mode: ViewMode): SectionPlugin[] {
	return sectionRenderers(mode).map((s) => ({ id: s.id, claims: (md: string) => s.claims(md) }))
}

export function cardActions(row: CardRow): CardAction[] {
	return allPlugins().flatMap((p) => p.cardActions ?? []).filter((a) => !a.when || a.when(row))
}

export function protocolHandler(name: string): ProtocolHandler | undefined {
	for (const plugin of allPlugins()) {
		const handler = plugin.protocolHandlers?.[name]
		if (handler) {
			return handler
		}
	}
	return undefined
}

export function panels(page?: PageInfo): SidePanel[] {
	return allPlugins().flatMap((p) => p.panels ?? []).filter((panel) => !page || !panel.when || panel.when(page))
}

export function pageHeaders(page: PageInfo): PageHeader[] {
	return allPlugins().flatMap((p) => p.pageHeaders ?? []).filter((header) => header.when(page))
}

let current: (PageInfo & { helpers: PluginHelpers }) | null = null

/** Set by the page view, so plugins that listen to document events can act on the page on screen. */
export function setCurrentPage(page: (PageInfo & { helpers: PluginHelpers }) | null): void {
	current = page
}

export function currentPage(): (PageInfo & { helpers: PluginHelpers }) | null {
	return current
}

export function editorExtensions(info: PageInfo & { helpers: PluginHelpers }): cmState.Extension[] {
	return allPlugins().flatMap((p) => p.editorExtensions ?? []).map((e) => (typeof e === 'function' ? e(info) : e))
}

/** Helpers bound to a wiki; writes need edit access and the working copy. */
export function makeHelpers(wikiId: number, canWrite: boolean, options: {
	pages: PluginHelpers['pages']
	loadNote: PluginHelpers['loadNote']
	notify: PluginHelpers['notify']
	refresh: PluginHelpers['refresh']
	/** The context the page renders with, for renderMarkdown. */
	renderContext: () => RenderContext
	onWritten?: (path: string) => void
	/** A data file changed: drop cached rows so bases read it again. */
	onDataWritten?: (path: string) => void
}): PluginHelpers {
	return {
		async setProperties(path, patch, message) {
			if (!canWrite) {
				throw new Error('You can only change pages while editing the working copy')
			}
			await api.setProperties(wikiId, path, patch, message)
			options.onWritten?.(path)
		},
		pages: options.pages,
		loadNote: options.loadNote,
		loadApprovedScript: (path) => api.approvedScript(wikiId, path),
		notify: options.notify,
		refresh: options.refresh,
		renderMarkdown: async (markdown) => (await renderMarkdown(markdown, { ...options.renderContext(), sectionPlugins: [] })).html,
		readRows: (path, pointer = '') => api.fileText(wikiId, path).then((text) => parseDataFile(path, text, pointer)),
		async addRow(path, row, rowOptions = {}) {
			if (!canWrite) {
				throw new Error('You can only change data files while editing the working copy')
			}
			await api.addDataRow(wikiId, path, row, rowOptions.pointer ?? '', rowOptions.message)
			options.onDataWritten?.(path)
			options.refresh()
		},
		async updateRows(path, match, patch, rowOptions = {}) {
			if (!canWrite) {
				throw new Error('You can only change data files while editing the working copy')
			}
			const { updated } = await api.updateDataRows(wikiId, path, match.field, match.value, patch, rowOptions.pointer ?? '', rowOptions.message)
			if (updated > 0) {
				options.onDataWritten?.(path)
				options.refresh()
			}
			return updated
		},
	}
}

declare global {
	interface Window {
		NextWiki?: {
			version: number
			register: typeof register
			/** The page on screen, with helpers bound to it, or null outside a page. */
			currentPage: typeof currentPage
			/** IDs of the plugins that registered. */
			registeredPlugins: () => string[]
			/** Shared CodeMirror modules, so plugin extensions use the editor's instances. */
			codemirror: { state: typeof cmState, view: typeof cmView, editorLivePreviewField: typeof editorLivePreviewField }
		}
	}
}

/** Publishes the plugin interface on window and tells waiting plugins. */
export function exposePluginApi(): void {
	if (window.NextWiki) {
		return
	}
	window.NextWiki = {
		version: 2,
		register,
		currentPage,
		registeredPlugins: () => [...plugins.keys()],
		codemirror: { state: cmState, view: cmView, editorLivePreviewField },
	}
	window.dispatchEvent(new CustomEvent('nextwiki:ready'))
}
