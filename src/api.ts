/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

export interface Wiki {
	id: number
	title: string
	rootFileId: number
	homePage: string | null
	publicEnabled: boolean
	publicSlug: string | null
	publishDefault: 'opt-in' | 'all'
	createdAt: number
}

export interface ObsidianSettings {
	attachmentFolderPath: string
	useMarkdownLinks: boolean
	newLinkFormat: string
}

export interface PageInfo {
	id: number
	wikiId: number
	fileId: number
	path: string
	name: string
	title: string
	frontmatter: string | null
	tags: string[]
	links: Array<{ target: string, embed: boolean }>
	size: number
	mtime: number
	headRevId: number | null
	publishedRevId: number | null
	publishedAt: number | null
	publishedBy: string | null
	publishedTitle: string | null
	publishFlag: boolean | null
	unpublishedChanges: boolean
	public?: boolean
}

export interface Revision {
	id: number
	pageId: number
	parentId: number | null
	hash: string
	path: string
	author: string | null
	source: 'web' | 'sync' | 'import' | 'restore'
	message: string | null
	pinned: boolean
	createdAt: number
	updatedAt: number
}

export interface Draft {
	pageId: number
	baseRevId: number | null
	baseEtag: string | null
	content: string | null
	updatedAt: number
}

export interface PageDetail {
	page: PageInfo
	deleted: boolean
	working: { content: string, etag: string } | null
	head: Revision | null
	published: { revision: Revision, content: string, public: boolean } | null
	draft: Draft | null
}

export interface Conflict {
	content: string
	etag: string
	revisionId: number | null
}

export class ApiError extends Error {
	constructor(message: string, public status: number, public data: Record<string, unknown> = {}) {
		super(message)
	}
}

const base = (path: string) => generateUrl(`/apps/nextwiki/api${path}`)

async function call<T>(promise: Promise<{ data: T }>): Promise<T> {
	try {
		return (await promise).data
	} catch (e) {
		const response = (e as { response?: { status: number, data?: Record<string, unknown> } }).response
		if (response) {
			throw new ApiError(String(response.data?.error ?? 'Request failed'), response.status, response.data ?? {})
		}
		throw e
	}
}

export const api = {
	listWikis: () => call<{ wikis: Wiki[] }>(axios.get(base('/wikis'))).then((r) => r.wikis),
	createWiki: (path: string, title?: string) => call<{ wiki: Wiki, indexed: { pages: number } }>(axios.post(base('/wikis'), { path, title })),
	getWiki: (id: number) => call<{ wiki: Wiki, rootPath: string, obsidian: ObsidianSettings }>(axios.get(base(`/wikis/${id}`))),
	updateWiki: (id: number, settings: Partial<Pick<Wiki, 'title' | 'homePage' | 'publicEnabled' | 'publicSlug' | 'publishDefault'>>) =>
		call<{ wiki: Wiki }>(axios.put(base(`/wikis/${id}`), settings)).then((r) => r.wiki),
	deleteWiki: (id: number) => call(axios.delete(base(`/wikis/${id}`))),
	reindex: (id: number) => call<{ indexed: { pages: number, deleted: number } }>(axios.post(base(`/wikis/${id}/reindex`))),
	listPages: (id: number) => call<{ pages: PageInfo[], files: string[] }>(axios.get(base(`/wikis/${id}/pages`))),
	createPage: (id: number, path: string, content = '') => call<{ page: PageInfo }>(axios.post(base(`/wikis/${id}/pages`), { path, content })).then((r) => r.page),
	getPage: (id: number, path: string) => call<PageDetail>(axios.get(base(`/wikis/${id}/page`), { params: { path } })),
	content: (id: number, path: string, version: 'working' | 'published' = 'working') =>
		call<{ content: string }>(axios.get(base(`/wikis/${id}/content`), { params: { path, version } })).then((r) => r.content),
	savePage: (id: number, path: string, content: string, etag: string | null, message?: string) =>
		call<{ page: PageInfo, working: { content: string, etag: string }, head: Revision }>(axios.put(base(`/wikis/${id}/page`), { path, content, etag, message })),
	publish: (id: number, path: string, message?: string, revisionId?: number) =>
		call<{ page: PageInfo, public: boolean }>(axios.post(base(`/wikis/${id}/page/publish`), { path, message, revisionId })),
	unpublish: (id: number, path: string) => call<{ page: PageInfo }>(axios.post(base(`/wikis/${id}/page/unpublish`), { path })),
	revisions: (id: number, path: string) => call<{ revisions: Revision[] }>(axios.get(base(`/wikis/${id}/page/revisions`), { params: { path } })).then((r) => r.revisions),
	revision: (id: number, path: string, revisionId: number) =>
		call<{ revision: Revision, content: string }>(axios.get(base(`/wikis/${id}/page/revision`), { params: { path, id: revisionId } })),
	restore: (id: number, path: string, revisionId: number) => call<{ page: PageInfo }>(axios.post(base(`/wikis/${id}/page/restore`), { path, revisionId })),
	putDraft: (id: number, path: string, content: string, baseRevId: number | null, baseEtag: string | null) =>
		call(axios.put(base(`/wikis/${id}/page/draft`), { path, content, baseRevId, baseEtag })),
	deleteDraft: (id: number, path: string) => call(axios.delete(base(`/wikis/${id}/page/draft`), { params: { path } })),
	fileUrl: (id: number, path: string) => `${base(`/wikis/${id}/file`)}?path=${encodeURIComponent(path)}`,
	fileText: (id: number, path: string) => call<string>(axios.get(base(`/wikis/${id}/file`), { params: { path }, responseType: 'text', transformResponse: (r) => r })),
	upload: (id: number, file: File, pagePath: string) => {
		const form = new FormData()
		form.append('file', file)
		form.append('pagePath', pagePath)
		return call<{ path: string, name: string }>(axios.post(base(`/wikis/${id}/attachments`), form))
	},
}

/** URL of a page in the app, for links and the router. */
export function pageUrl(wikiId: number, path: string, fragment?: string): string {
	const encoded = path.split('/').map(encodeURIComponent).join('/')
	return generateUrl(`/apps/nextwiki/w/${wikiId}/${encoded}`) + (fragment ? `#${fragment}` : '')
}
