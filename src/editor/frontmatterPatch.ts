/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { parseDocument } from 'yaml'

/**
 * Sets or removes (null) top-level frontmatter properties in a note's text,
 * keeping the rest of the YAML and the body as they are. Used while editing,
 * so a plugin's change lands in the editor and goes in with the next Save.
 */
export function patchFrontmatter(markdown: string, patch: Record<string, unknown>): string {
	const bom = markdown.startsWith('\uFEFF') ? '\uFEFF' : ''
	const text = bom ? markdown.slice(1) : markdown
	const eol = text.includes('\r\n') ? '\r\n' : '\n'
	const open = text.match(/^---[ \t]*\r?\n/)
	let raw = ''
	let body = text
	if (open) {
		const rest = text.slice(open[0].length)
		const close = rest.match(/^(---|\.\.\.)[ \t]*(\r?\n|$)/m)
		if (close && close.index !== undefined) {
			raw = rest.slice(0, close.index)
			body = rest.slice(close.index + close[0].length)
		}
	}
	const doc = parseDocument(raw)
	if (doc.errors.length) {
		throw new Error(`The page's properties are not valid YAML: ${doc.errors[0].message}`)
	}
	for (const [key, value] of Object.entries(patch)) {
		if (value === null) {
			doc.delete(key)
		} else {
			doc.set(key, value)
		}
	}
	const yamlText = doc.contents && String(doc).trim() !== '{}' ? String(doc).replace(/\n$/, '') : ''
	if (yamlText === '') {
		return bom + body
	}
	const front = `---${eol}${yamlText.split('\n').join(eol)}${eol}---${eol}`
	return bom + front + (open ? body : (body.startsWith('\n') || body.startsWith('\r\n') ? body : eol + body))
}
