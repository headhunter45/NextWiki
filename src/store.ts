/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Shared state: the user's wikis and, for the open wiki, its pages and file
 * list. Small enough that plain reactive state is enough.
 */

import { computed, reactive } from 'vue'
import { api, type IndexState, type ObsidianSettings, type PageInfo, type Wiki } from './api.ts'
import { parseProperties } from './render/frontmatter.ts'
import { LinkResolver } from './render/resolve.ts'
import type { BaseRow } from './render/bases/engine.ts'
import { type DataRecord, parseDataFile, propertiesByFile, recordsToRows } from './render/bases/data.ts'

interface State {
	wikis: Wiki[]
	wikisLoaded: boolean
	current: {
		wiki: Wiki
		rootPath: string
		obsidian: ObsidianSettings
		pages: PageInfo[]
		files: string[]
		/** Properties for files from the wiki's property files. */
		fileProperties: Map<string, DataRecord>
		/** Progress of indexing the wiki's pages, if it has been indexed in the background. */
		indexing: IndexState | null
	} | null
	loading: boolean
	error: string | null
}

export const state = reactive<State>({
	wikis: [],
	wikisLoaded: false,
	current: null,
	loading: false,
	error: null,
})

export async function loadWikis(): Promise<void> {
	state.wikis = await api.listWikis()
	state.wikisLoaded = true
}

export async function openWiki(id: number, force = false): Promise<void> {
	if (!force && state.current?.wiki.id === id) {
		return
	}
	state.loading = true
	state.error = null
	try {
		const [info, list] = await Promise.all([api.getWiki(id), api.listPages(id)])
		state.current = { wiki: info.wiki, rootPath: info.rootPath, obsidian: info.obsidian, pages: list.pages, files: list.files, fileProperties: new Map(), indexing: info.indexing ?? null }
		dataCache.clear()
		loadPropertyFiles().catch(() => undefined)
	} catch (e) {
		state.current = null
		state.error = e instanceof Error ? e.message : String(e)
	} finally {
		state.loading = false
	}
}

export async function refreshPages(): Promise<void> {
	if (!state.current) {
		return
	}
	const list = await api.listPages(state.current.wiki.id)
	state.current.pages = list.pages
	state.current.files = list.files
}

export function updatePage(page: PageInfo): void {
	if (!state.current) {
		return
	}
	const i = state.current.pages.findIndex((p) => p.id === page.id)
	if (i === -1) {
		state.current.pages.push(page)
		state.current.pages.sort((a, b) => a.path.localeCompare(b.path))
		if (!state.current.files.includes(page.path)) {
			state.current.files.push(page.path)
		}
	} else {
		state.current.pages[i] = { ...state.current.pages[i], ...page }
	}
}

/** Whether the signed-in user may edit and publish in the open wiki. */
export const canEdit = computed(() => state.current?.wiki.canEdit ?? false)

/**
 * The pages a reader sees: published pages at their published path and
 * title. Editors see every page as it is in the working copy.
 */
export function visiblePages(): PageInfo[] {
	const pages = state.current?.pages ?? []
	if (canEdit.value) {
		return pages
	}
	return pages
		.filter((p) => p.publishedRevId !== null)
		.map((p) => ({ ...p, path: p.publishedPath ?? p.path, title: p.publishedTitle ?? p.title }))
}

const dataCache = new Map<string, Promise<DataRecord[]>>()

/** Records of a CSV or JSON data file in the working copy, parsed once per wiki visit. */
export function dataRecords(path: string, pointer = ''): Promise<DataRecord[]> {
	const id = state.current?.wiki.id
	if (id === undefined) {
		return Promise.resolve([])
	}
	const key = `${path}#${pointer}`
	let pending = dataCache.get(key)
	if (!pending) {
		pending = api.fileText(id, path).then((text: string) => parseDataFile(path, text, pointer))
		dataCache.set(key, pending)
	}
	return pending
}

export function forgetData(): void {
	dataCache.clear()
}

async function loadPropertyFiles(): Promise<void> {
	const current = state.current
	if (!current) {
		return
	}
	const merged = new Map<string, DataRecord>()
	for (const file of current.wiki.settings?.propertyFiles ?? []) {
		try {
			for (const [path, props] of propertiesByFile(await dataRecords(file))) {
				merged.set(path, { ...(merged.get(path) ?? {}), ...props })
			}
		} catch {
			// A broken property file shouldn't break the wiki; Bases just lack its properties.
		}
	}
	if (state.current === current) {
		current.fileProperties = merged
	}
}

export { recordsToRows }

/** Page data handed to plugins. */
export function pluginPages(): Array<{ path: string, title: string, frontmatter: Record<string, unknown> }> {
	return visiblePages().map((p) => ({ path: p.path, title: p.title, frontmatter: parseProperties(p.frontmatter).properties }))
}

export const resolver = computed(() => new LinkResolver(state.current?.files ?? []))

export function findPage(path: string): PageInfo | undefined {
	return state.current?.pages.find((p) => p.path === path)
}

/**
 * Pages that link to the given page.
 */
export function backlinks(path: string): PageInfo[] {
	const r = resolver.value
	return (state.current?.pages ?? []).filter((page) =>
		page.path !== path && page.links.some((link) => r.resolve(link.target.split('#')[0].split('|')[0], page.path) === path),
	)
}

/**
 * Rows for Bases views, from the index of the working copies.
 */
export function baseRows(): BaseRow[] {
	const r = resolver.value
	const extra = state.current?.fileProperties ?? new Map<string, DataRecord>()
	const pageRows: BaseRow[] = (state.current?.pages ?? []).map((page) => ({
		path: page.path,
		// A note's own frontmatter wins over a property file.
		properties: { ...(extra.get(page.path) ?? {}), ...parseProperties(page.frontmatter).properties },
		tags: page.tags,
		links: page.links
			.map((link) => r.resolve(link.target.split('#')[0].split('|')[0], page.path))
			.filter((p): p is string => p !== null),
		size: page.size,
		mtime: page.mtime * 1000,
	}))
	// Files that can't have frontmatter (3D models, audio) show up in Bases
	// when a property file describes them.
	const files = new Set(state.current?.files ?? [])
	for (const [path, properties] of extra) {
		if (!/\.md$/i.test(path) && files.has(path)) {
			pageRows.push({ path, properties, tags: [], links: [], size: 0, mtime: 0 })
		}
	}
	return pageRows
}
