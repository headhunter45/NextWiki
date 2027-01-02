/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { reactive } from 'vue'
import type { PageInfo } from './api.ts'
import { parseProperties } from './render/frontmatter.ts'
import type { BaseRow } from './render/bases/engine.ts'
import type { PublicPageSummary, PublicSite } from './publicContext.ts'

export const site = reactive({
	/** `s` for the public site, `l` for a private share link. */
	kind: 's' as 's' | 'l',
	/** The site's slug or the link's token. */
	slug: '',
	/** A share link whose password this browser hasn't given yet. */
	locked: false,
	title: '',
	homePage: null as string | null,
	pages: [] as PublicPageSummary[],
	files: [] as string[],
	loaded: false,
	error: null as string | null,
})

const contentCache = new Map<string, Promise<string | null>>()

export function apiBase(): string {
	return site.kind === 'l'
		? generateUrl(`/apps/nextwiki/api/link/${site.slug}`)
		: generateUrl(`/apps/nextwiki/api/public/${site.slug}`)
}

export function siteBase(): string {
	return generateUrl(`/apps/nextwiki/${site.kind}/${site.slug}/`)
}

export async function loadSite(slug: string, kind: 's' | 'l' = 's', locked = false): Promise<void> {
	site.slug = slug
	site.kind = kind
	site.locked = locked
	if (locked) {
		site.loaded = true
		return
	}
	try {
		const { data } = await axios.get(`${apiBase()}/pages`)
		site.title = data.wiki.title
		site.homePage = data.wiki.homePage
		site.pages = data.pages
		site.files = data.files
	} catch (e) {
		if ((e as { response?: { status?: number } }).response?.status === 401) {
			site.locked = true
		} else {
			site.error = 'This wiki is not available.'
		}
	} finally {
		site.loaded = true
	}
}

/**
 * Gives a share link's password. Resolves to false when it is wrong.
 */
export async function unlock(password: string): Promise<boolean> {
	try {
		await axios.post(`${apiBase()}/unlock`, { password })
	} catch (e) {
		if ((e as { response?: { status?: number } }).response?.status === 403) {
			return false
		}
		throw e
	}
	contentCache.clear()
	site.loaded = false
	await loadSite(site.slug, site.kind, false)
	return true
}

export function loadPublished(path: string): Promise<string | null> {
	let cached = contentCache.get(path)
	if (!cached) {
		cached = axios.get(`${apiBase()}/page`, { params: { path } })
			.then(({ data }) => String(data.content))
			.catch(() => null)
		contentCache.set(path, cached)
	}
	return cached
}

/** A page's public address: its permalink, or its path. */
export function addressOf(path: string): string {
	return site.pages.find((p) => p.path === path)?.address ?? path
}

/** The page a visitor's address points to: by permalink first, then by path. */
export function pageAt(address: string): PublicPageSummary | undefined {
	const key = address.replace(/^\/+|\/+$/g, '')
	return site.pages.find((p) => (p.address ?? p.path) === key) ?? site.pages.find((p) => p.path === key)
}

export function publicSite(): PublicSite {
	return { base: siteBase(), api: apiBase(), files: site.files, loadPublished, addressOf }
}

/** Bases rows on public pages: published properties of public pages only. */
export function publicBaseRows(): BaseRow[] {
	return site.pages.map((page) => {
		const properties = parseProperties(page.frontmatter).properties
		const tags = Array.isArray(properties.tags) ? properties.tags.map((t) => String(t).replace(/^#/, '')) : []
		return { path: page.path, properties, tags, links: [], size: 0, mtime: (page.publishedAt ?? 0) * 1000 }
	})
}

/** Page summaries shaped for the shared page tree builder. */
export function treePages(): PageInfo[] {
	return site.pages.map((page, i) => ({
		id: i + 1,
		wikiId: 0,
		fileId: 0,
		path: page.path,
		name: page.path.replace(/^.*\//, '').replace(/\.md$/i, ''),
		title: page.title,
		frontmatter: null,
		tags: [],
		links: [],
		size: 0,
		mtime: page.publishedAt ?? 0,
		headRevId: null,
		publishedRevId: 1,
		publishedAt: page.publishedAt,
		publishedBy: null,
		publishedTitle: page.title,
		publishFlag: true,
		publishedPath: page.path,
		unpublishedChanges: false,
		pendingChange: null,
		deleted: false,
	}))
}
