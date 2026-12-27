/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Link helpers for the editor: `[[` autocomplete for pages, `#` headings and
 * `^` blocks inside a link, and hover previews of linked pages.
 */

import type { CompletionContext, CompletionResult } from '@codemirror/autocomplete'
import { hoverTooltip, type Tooltip } from '@codemirror/view'
import type { Extension } from '@codemirror/state'

export interface LinkTarget {
	label: string
	detail?: string
}

export interface LinkSources {
	targets(): LinkTarget[]
	resolve(target: string): string | null
	/** Markdown of a page, for headings, block ids and previews. */
	loadNote(path: string): Promise<string | null>
}

/** Headings in a note (`## Title`), skipping code blocks and frontmatter. */
export function noteHeadings(markdown: string): string[] {
	const out: string[] = []
	let fence: string | null = null
	const body = markdown.replace(/^---\n[\s\S]*?\n---\n/, '')
	for (const line of body.split('\n')) {
		const f = /^\s*(`{3,}|~{3,})/.exec(line)
		if (f) {
			fence = fence === null ? f[1] : (line.trim().startsWith(fence) ? null : fence)
			continue
		}
		if (fence === null) {
			const m = /^#{1,6}\s+(.+?)\s*#*\s*$/.exec(line)
			if (m) {
				out.push(m[1])
			}
		}
	}
	return out
}

/** Block ids (`text ^id`) in a note, with the text before them. */
export function noteBlocks(markdown: string): Array<{ id: string, text: string }> {
	const out: Array<{ id: string, text: string }> = []
	for (const line of markdown.split('\n')) {
		const m = /^(.*?)\s\^([A-Za-z0-9-]+)\s*$/.exec(line)
		if (m) {
			out.push({ id: m[2], text: m[1].trim().slice(0, 60) })
		}
	}
	return out
}

export function linkCompletion(sources: LinkSources) {
	return async (context: CompletionContext): Promise<CompletionResult | null> => {
		const before = context.matchBefore(/!?\[\[[^\]\n]*/)
		if (!before) {
			return null
		}
		const inner = before.text.slice(before.text.indexOf('[[') + 2)
		const start = before.from + before.text.indexOf('[[') + 2
		const hash = inner.indexOf('#')
		if (hash === -1) {
			return {
				from: start,
				options: sources.targets().map((target) => ({ label: target.label, detail: target.detail, apply: `${target.label}]]` })),
				validFor: /^[^\]#|\n]*$/,
			}
		}
		const file = inner.slice(0, hash)
		const path = file === '' ? null : sources.resolve(file)
		const markdown = path ? await sources.loadNote(path) : null
		if (markdown === null) {
			return null
		}
		const rest = inner.slice(hash + 1)
		if (rest.startsWith('^')) {
			return {
				from: start + hash + 2,
				options: noteBlocks(markdown).map((b) => ({ label: b.id, detail: b.text, apply: `${b.id}]]` })),
				validFor: /^[\w-]*$/,
			}
		}
		return {
			from: start + hash + 1,
			options: noteHeadings(markdown).map((h) => ({ label: h, apply: `${h}]]` })),
			validFor: /^[^\]|\n]*$/,
		}
	}
}

/** Shows the start of a linked page when hovering over `[[Page]]`. */
export function linkHover(sources: LinkSources): Extension {
	return hoverTooltip(async (view, pos): Promise<Tooltip | null> => {
		const line = view.state.doc.lineAt(pos)
		for (const match of line.text.matchAll(/!?\[\[([^\]\n]+?)\]\]/g)) {
			const from = line.from + (match.index ?? 0)
			const to = from + match[0].length
			if (pos < from || pos > to) {
				continue
			}
			const file = match[1].split('|')[0].split('#')[0]
			const path = file ? sources.resolve(file) : null
			if (!path || !/\.md$/i.test(path)) {
				return null
			}
			const markdown = await sources.loadNote(path)
			if (markdown === null) {
				return null
			}
			const text = markdown.replace(/^---\n[\s\S]*?\n---\n/, '').trim().slice(0, 400)
			return {
				pos: from,
				end: to,
				above: true,
				create: () => {
					const dom = document.createElement('div')
					dom.className = 'cm-nw-hover'
					const title = document.createElement('strong')
					title.textContent = path.replace(/^.*\//, '').replace(/\.md$/i, '')
					const body = document.createElement('div')
					body.textContent = text + (markdown.length > 400 ? '…' : '')
					dom.append(title, body)
					return { dom }
				},
			}
		}
		return null
	}, { hoverTime: 400 })
}
