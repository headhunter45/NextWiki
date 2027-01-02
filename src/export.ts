/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The static export, rendered in the browser with the same renderer as the
 * preview. The server sends the published markdown of every exported page and
 * the files visitors may link to; this module turns each page into HTML with
 * links that work from a plain web server, bakes Bases views into sortable
 * tables (each also saved as JSON), and sends it all back to be written into
 * the export folder.
 */

import { api, type ExportNavNode, type ExportPlan, type PageInfo } from './api.ts'
import { type BaseRow, evaluateBase, parseBase } from './render/bases/engine.ts'
import { parseDataFile, parseSource, recordColumns, recordsToRows } from './render/bases/data.ts'
import { parseProperties } from './render/frontmatter.ts'
import { defaultDirectives, renderMarkdown } from './render/index.ts'
import { buildTree, type TreeNode } from './tree.ts'
import { outFile, pageLink, relativeUrl } from './exportPaths.ts'

export { outFile, pageLink, relativeUrl }

export interface ExportResult {
	written: number
	unchanged: number
	removed: number
	pages: number
	folder: string
}

function escapeHtml(text: string): string {
	return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
}

function slug(text: string): string {
	return text.toLowerCase().replace(/\.md$/, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) || 'page'
}

function navNodes(nodes: TreeNode[]): ExportNavNode[] {
	return nodes.map((node) => ({
		label: node.label,
		path: node.page?.path,
		children: node.children.length ? navNodes(node.children) : undefined,
	}))
}

function treePage(page: ExportPlan['pages'][number], i: number): PageInfo {
	return {
		id: i + 1, wikiId: 0, fileId: 0, path: page.path, name: page.path.replace(/^.*\//, '').replace(/\.md$/i, ''), title: page.title,
		frontmatter: page.frontmatter, tags: [], links: [], size: 0, mtime: page.publishedAt ?? 0, headRevId: null, publishedRevId: 1,
		publishedAt: page.publishedAt, publishedBy: null, publishedTitle: page.title, publishFlag: true, publishedPath: page.path,
		unpublishedChanges: false, pendingChange: null, deleted: false,
	}
}

export async function exportSite(wikiId: number, homePage: string | null, folderNotes: 'beside' | 'inside', onProgress?: (done: number, total: number) => void): Promise<ExportResult> {
	const plan = await api.exportPlan(wikiId)
	if (!plan.folder) {
		throw new Error('Choose an export folder in the wiki settings first')
	}
	const byPath = new Map(plan.pages.map((p) => [p.path, p]))
	const addressOf = (path: string) => byPath.get(path)?.address
	const files = new Set(plan.files)
	const rows: BaseRow[] = plan.pages.map((page) => {
		const properties = parseProperties(page.frontmatter).properties
		const tags = Array.isArray(properties.tags) ? properties.tags.map((t) => String(t).replace(/^#/, '')) : []
		return { path: page.path, properties, tags, links: [], size: 0, mtime: (page.publishedAt ?? 0) * 1000 }
	})
	const directives = defaultDirectives().publicOnly()
	const rendered: Record<string, { html: string }> = {}
	const data: Record<string, string> = {}
	const search: Array<{ url: string, title: string, text: string }> = []

	let done = 0
	for (const page of plan.pages) {
		const file = outFile(page.path, homePage, page.address)
		const result = await renderMarkdown(page.content, {
			path: page.path,
			files: plan.files,
			pageHref: (target, fragment) => pageLink(file, target, homePage, fragment, addressOf(target)),
			fileUrl: (target) => (files.has(target) && !/\.md$/i.test(target) ? relativeUrl(file, target) : null),
			loadNote: async (target) => byPath.get(target)?.content ?? null,
			directives,
			sectionPlugins: [],
		})
		const doc = new DOMParser().parseFromString(`<div id="root">${result.html}</div>`, 'text/html')
		const root = doc.getElementById('root')!
		let n = 0
		for (const node of Array.from(root.querySelectorAll<HTMLElement>('.nw-base'))) {
			n++
			const name = `${slug(page.path)}-${n}.json`
			try {
				const baked = await bakeBase(wikiId, page.path, file, node, rows, files, homePage, addressOf)
				data[name] = JSON.stringify(baked.json)
				node.outerHTML = baked.html
			} catch (e) {
				node.textContent = `Could not export this base: ${e instanceof Error ? e.message : String(e)}`
			}
		}
		rendered[page.path] = { html: root.innerHTML }
		search.push({ url: outFile(page.path, homePage, page.address).replace(/index\.html$/, ''), title: page.title, text: (root.textContent ?? '').replace(/\s+/g, ' ').trim().slice(0, 5000) })
		onProgress?.(++done, plan.pages.length)
	}

	const nav = navNodes(buildTree(plan.pages.map(treePage), homePage, folderNotes))
	return api.exportWrite(wikiId, { pages: rendered, nav, data, search: JSON.stringify(search) })
}

async function bakeBase(wikiId: number, pagePath: string, file: string, node: HTMLElement, rows: BaseRow[], files: Set<string>, homePage: string | null, addressOf: (path: string) => string | undefined) {
	let source = node.dataset.baseSource ? decodeURIComponent(node.dataset.baseSource) : undefined
	const fetchPublished = async (path: string) => {
		const response = await fetch(api.publishedFileUrl(wikiId, pagePath, path), { credentials: 'same-origin' })
		if (!response.ok) {
			throw new Error(`${path} is not published with this page`)
		}
		return response.text()
	}
	if (source === undefined && node.dataset.basePath) {
		source = await fetchPublished(node.dataset.basePath)
	}
	const spec = parseBase(source ?? '')
	const dataSource = parseSource(spec.source)
	let inputRows = rows
	let defaultOrder: string[] | undefined
	if (dataSource) {
		const records = parseDataFile(dataSource.file, await fetchPublished(dataSource.file), dataSource.pointer)
		inputRows = recordsToRows(dataSource.file, records)
		defaultOrder = recordColumns(records)
	}
	const result = evaluateBase(spec, inputRows, { view: node.dataset.baseView || undefined, thisPath: pagePath, defaultOrder })
	const link = (target: string, text: string) => {
		if (/^https?:\/\//i.test(target)) {
			return `<a href="${escapeHtml(target)}">${escapeHtml(text)}</a>`
		}
		return files.has(target) && /\.md$/i.test(target) ? `<a href="${escapeHtml(pageLink(file, target, homePage, undefined, addressOf(target)))}">${escapeHtml(text)}</a>` : escapeHtml(text)
	}
	const head = result.columns.map((c) => `<th>${escapeHtml(c.label)}</th>`).join('')
	const bodies = result.groups.map((group) => {
		const heading = group.key ? `<tr class="nw-base-group"><th colspan="${result.columns.length}">${escapeHtml(group.key.text)}</th></tr>` : ''
		const lines = group.rows.map((row) => {
			const cells = result.columns.map((column, ci) => {
				const cell = row.cells[column.id]
				if (!cell) {
					return '<td></td>'
				}
				const sortKey = typeof cell.value === 'number' || typeof cell.value === 'boolean' ? ` data-sort="${escapeHtml(String(cell.value))}"` : ''
				const content = (ci === 0 && column.id.startsWith('file.')) ? link(row.path, cell.text) : cell.link ? link(cell.link, cell.text) : escapeHtml(cell.text)
				return `<td${sortKey}>${content}</td>`
			}).join('')
			return `<tr>${cells}</tr>`
		}).join('')
		return `<tbody>${heading}${lines}</tbody>`
	}).join('')
	const title = result.views.length ? `<div class="nw-base-title">${escapeHtml(String(result.view.name ?? result.views[0]))}</div>` : ''
	return {
		html: `${title}<table class="nw-sortable"><thead><tr>${head}</tr></thead>${bodies}</table>`,
		json: {
			view: result.view.name ?? null,
			columns: result.columns,
			rows: result.groups.flatMap((g) => g.rows.map((r) => Object.fromEntries(result.columns.map((c) => [c.id, r.cells[c.id]?.value ?? null])))),
		},
	}
}
