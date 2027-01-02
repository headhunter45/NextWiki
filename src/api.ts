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
	settings: WikiSettings
	/** The signed-in user's access: edit (and publish) or read. */
	access: 'edit' | 'read' | null
	canEdit: boolean
}

export interface WikiSettings {
	folderNotes: 'beside' | 'inside'
	exportFolder: string | null
	propertyFiles: string[]
	approvedScripts: Record<string, string>
	/** Publish every save, for personal wikis. */
	autoPublish?: boolean
	/** Keep every version, or thin old ones like Nextcloud's file versions. */
	historyRetention?: 'all' | 'thin'
}

export interface ExportPlan {
	folder: string | null
	pages: Array<{ path: string, address?: string, title: string, content: string, frontmatter: string | null, publishedAt: number | null }>
	files: string[]
}

export interface ExportNavNode {
	label: string
	path?: string
	children?: ExportNavNode[]
}

export type PendingChange = 'new' | 'edited' | 'moved' | 'deleted'

/** Progress of indexing a wiki's pages in chunks on the server. */
export interface IndexState {
	state: 'queued' | 'running' | 'done' | 'failed'
	done: number
	total: number
	error: string | null
}

/** A large publish that runs in chunks on the server. */
export interface PublishJob {
	id: number
	wikiId: number
	state: 'queued' | 'running' | 'done' | 'failed'
	total: number
	done: number
	published: number
	/** Pages the job went through but couldn't publish. */
	skipped: number
	error: string | null
	/** Pages still to publish. */
	pageIds: number[]
}

/** What publishing answers: the published pages, or a job for a large batch. */
export type PublishResult = { published: number, pageIds: number[], skipped?: number } | { job: PublishJob }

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
	/** Where readers see the page; differs from path after an unpublished move. */
	publishedPath: string | null
	unpublishedChanges: boolean
	pendingChange: PendingChange | null
	deleted: boolean
	public?: boolean
}

export interface Revision {
	id: number
	pageId: number
	parentId: number | null
	hash: string
	path: string
	author: string | null
	source: 'web' | 'sync' | 'import' | 'restore' | 'plugin'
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
	/** Whether a deleted page goes to the Nextcloud trash for this user. */
	trashbin?: boolean
	/** Conflicted copies the desktop client left beside the page, newest first (editors only). */
	conflicts?: ConflictCopy[]
}

export interface ConflictCopy {
	path: string
	/** Unix seconds. */
	mtime: number
	size: number
}

export interface ShareLink {
	token: string
	/** '' for the whole wiki. */
	folder: string
	label: string
	hasPassword: boolean
	/** Unix seconds. */
	expiresAt: number | null
	expired: boolean
	createdBy: string
	createdAt: number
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
	createWiki: (path: string, title?: string) => call<{ wiki: Wiki, indexing: IndexState }>(axios.post(base('/wikis'), { path, title })),
	getWiki: (id: number) => call<{ wiki: Wiki, rootPath: string, obsidian: ObsidianSettings, indexing?: IndexState | null }>(axios.get(base(`/wikis/${id}`))),
	updateWiki: (id: number, settings: Partial<Pick<Wiki, 'title' | 'homePage' | 'publicEnabled' | 'publicSlug' | 'publishDefault'> & Omit<WikiSettings, 'approvedScripts'>>) =>
		call<{ wiki: Wiki }>(axios.put(base(`/wikis/${id}`), settings)).then((r) => r.wiki),
	deleteWiki: (id: number) => call(axios.delete(base(`/wikis/${id}`))),
	reindex: (id: number) => call<{ indexing: IndexState }>(axios.post(base(`/wikis/${id}/reindex`))).then((r) => r.indexing),
	stepIndexJob: (id: number) => call<{ indexing: IndexState | null }>(axios.post(base(`/wikis/${id}/index-job`))).then((r) => r.indexing),
	listPages: (id: number) => call<{ pages: PageInfo[], files: string[] }>(axios.get(base(`/wikis/${id}/pages`))),
	createPage: (id: number, path: string, content = '') => call<{ page: PageInfo }>(axios.post(base(`/wikis/${id}/pages`), { path, content })).then((r) => r.page),
	getPage: (id: number, path: string) => call<PageDetail>(axios.get(base(`/wikis/${id}/page`), { params: { path } })),
	content: (id: number, path: string, version: 'working' | 'published' = 'working') =>
		call<{ content: string }>(axios.get(base(`/wikis/${id}/content`), { params: { path, version } })).then((r) => r.content),
	savePage: (id: number, path: string, content: string, etag: string | null, message?: string) =>
		call<{ page: PageInfo, working: { content: string, etag: string }, head: Revision }>(axios.put(base(`/wikis/${id}/page`), { path, content, etag, message })),
	publish: (id: number, path: string, message?: string, revisionId?: number) =>
		call<{ page: PageInfo, public: boolean }>(axios.post(base(`/wikis/${id}/page/publish`), { path, message, revisionId })),
	trashPage: (id: number, path: string) =>
		call<{ page: PageInfo, inTrash: boolean, published: boolean }>(axios.delete(base(`/wikis/${id}/page`), { params: { path } })),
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
	exportPlan: (id: number) => call<ExportPlan>(axios.get(base(`/wikis/${id}/export`))),
	exportWrite: (id: number, body: { pages: Record<string, { html: string }>, nav: ExportNavNode[], data: Record<string, string>, search: string }) =>
		call<{ result: { written: number, unchanged: number, removed: number, pages: number, folder: string } }>(axios.post(base(`/wikis/${id}/export`), body)).then((r) => r.result),
	publishedFileUrl: (id: number, page: string, path: string) => `${base(`/wikis/${id}/published-file`)}?page=${encodeURIComponent(page)}&path=${encodeURIComponent(path)}`,
	pending: (id: number) => call<{ pending: Array<{ page: PageInfo, change: PendingChange, source?: Revision['source'] | null }>, jobs?: PublishJob[] }>(axios.get(base(`/wikis/${id}/pending`))).then((r) => ({ items: r.pending, jobs: r.jobs ?? [] })),
	publishMany: (id: number, pageIds: number[], message?: string) =>
		call<PublishResult>(axios.post(base(`/wikis/${id}/publish`), { pageIds, message })),
	stepPublishJob: (id: number, jobId: number) => call<{ job: PublishJob }>(axios.post(base(`/wikis/${id}/publish-jobs/${jobId}`))).then((r) => r.job),
	setProperties: (id: number, path: string, patch: Record<string, unknown>, message?: string) =>
		call<{ page: PageInfo, working: { content: string, etag: string }, head: Revision }>(axios.put(base(`/wikis/${id}/page/properties`), { path, patch: JSON.stringify(patch), message })),
	addDataRow: (id: number, path: string, row: Record<string, unknown>, pointer = '', message?: string) =>
		call<{ added: number }>(axios.post(base(`/wikis/${id}/data-rows`), { path, pointer, row: JSON.stringify(row), message })),
	updateDataRows: (id: number, path: string, key: string, value: unknown, patch: Record<string, unknown>, pointer = '', message?: string) =>
		call<{ updated: number }>(axios.put(base(`/wikis/${id}/data-rows`), { path, pointer, key, value: typeof value === 'string' ? value : JSON.stringify(value), patch: JSON.stringify(patch), message })),
	conflictCopy: (id: number, path: string, copy: string) =>
		call<{ path: string, content: string, mtime: number, base: string | null }>(axios.get(base(`/wikis/${id}/page/conflict`), { params: { path, copy } })),
	resolveConflictCopy: (id: number, path: string, copy: string, content: string | null, etag: string | null) =>
		call<{ page: PageInfo, working: { content: string, etag: string }, head: Revision, conflicts: ConflictCopy[] }>(axios.post(base(`/wikis/${id}/page/conflict`), { path, copy, content, etag })),
	shareLinks: (id: number) => call<{ links: ShareLink[] }>(axios.get(base(`/wikis/${id}/share-links`))),
	createShareLink: (id: number, folder: string, label: string, password: string | null, expiresAt: number | null) =>
		call<{ token: string, links: ShareLink[] }>(axios.post(base(`/wikis/${id}/share-links`), { folder, label, password, expiresAt })),
	deleteShareLink: (id: number, token: string) => call<{ links: ShareLink[] }>(axios.delete(base(`/wikis/${id}/share-links/${token}`))),
	script: (id: number, path: string) => call<{ path: string, hash: string, approved: boolean, content: string | null }>(axios.get(base(`/wikis/${id}/script`), { params: { path } })),
	approvedScript: (id: number, path: string) =>
		call<{ content: string | null }>(axios.get(base(`/wikis/${id}/script`), { params: { path } })).then((r) => r.content).catch(() => null),
	approveScript: (id: number, path: string, hash: string) => call<{ wiki: Wiki }>(axios.post(base(`/wikis/${id}/script/approve`), { path, hash })).then((r) => r.wiki),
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
