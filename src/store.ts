/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Shared state: the user's wikis and, for the open wiki, its pages and file
 * list. Small enough that plain reactive state is enough.
 */

import { computed, reactive } from 'vue'
import { api, type ObsidianSettings, type PageInfo, type Wiki } from './api.ts'
import { parseProperties } from './render/frontmatter.ts'
import { LinkResolver } from './render/resolve.ts'
import type { BaseRow } from './render/bases/engine.ts'

interface State {
	wikis: Wiki[]
	wikisLoaded: boolean
	current: {
		wiki: Wiki
		rootPath: string
		obsidian: ObsidianSettings
		pages: PageInfo[]
		files: string[]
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
		state.current = { wiki: info.wiki, rootPath: info.rootPath, obsidian: info.obsidian, pages: list.pages, files: list.files }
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
	return (state.current?.pages ?? []).map((page) => ({
		path: page.path,
		properties: parseProperties(page.frontmatter).properties,
		tags: page.tags,
		links: page.links
			.map((link) => r.resolve(link.target.split('#')[0].split('|')[0], page.path))
			.filter((p): p is string => p !== null),
		size: page.size,
		mtime: page.mtime * 1000,
	}))
}
