/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Source-level pass before markdown parsing:
 *
 * - removes `%%comments%%` (inline and multi-line), which are never shown
 *   or published;
 * - swaps each wikilink and embed for a placeholder token, so markdown
 *   emphasis, tables and escapes can't break them apart. The wikilink plugin
 *   turns the tokens back into links after parsing.
 *
 * Fenced code blocks and inline code are left untouched.
 */

export interface WikiToken {
	embed: boolean
	raw: string
}

const TOKEN_START = '\u0002nw'
const TOKEN_END = '\u0003'
export const TOKEN_PATTERN = /\u0002nw(\d+)\u0003/g

export interface Preprocessed {
	markdown: string
	tokens: WikiToken[]
}

export function preprocess(source: string): Preprocessed {
	const tokens: WikiToken[] = []
	const lines = source.replace(/\r\n?/g, '\n').split('\n')
	const out: string[] = []
	let fence: { char: string, length: number } | null = null
	let inComment = false

	for (const line of lines) {
		if (fence) {
			out.push(line)
			const close = line.match(/^ {0,3}(`{3,}|~{3,})\s*$/)
			if (close && close[1][0] === fence.char && close[1].length >= fence.length) {
				fence = null
			}
			continue
		}
		if (!inComment) {
			const open = line.match(/^ {0,3}(`{3,}|~{3,})/)
			if (open) {
				fence = { char: open[1][0], length: open[1].length }
				out.push(line)
				continue
			}
		}
		const [text, stillInComment] = processLine(line, inComment, tokens)
		inComment = stillInComment
		out.push(text)
	}
	return { markdown: out.join('\n'), tokens }
}

function processLine(line: string, inComment: boolean, tokens: WikiToken[]): [string, boolean] {
	let result = ''
	let i = 0
	while (i < line.length) {
		if (inComment) {
			const end = line.indexOf('%%', i)
			if (end === -1) {
				return [result, true]
			}
			i = end + 2
			inComment = false
			continue
		}
		const ch = line[i]
		if (ch === '`') {
			// Inline code: copy up to the matching run of backticks.
			let run = 1
			while (line[i + run] === '`') {
				run++
			}
			const fenceStr = '`'.repeat(run)
			const close = line.indexOf(fenceStr, i + run)
			if (close === -1) {
				result += line.slice(i, i + run)
				i += run
				continue
			}
			result += line.slice(i, close + run)
			i = close + run
			continue
		}
		if (ch === '%' && line[i + 1] === '%') {
			inComment = true
			i += 2
			continue
		}
		if (ch === '\\' && i + 1 < line.length) {
			result += line.slice(i, i + 2)
			i += 2
			continue
		}
		if (line.startsWith('[[', i) || line.startsWith('![[', i)) {
			const embed = ch === '!'
			const start = i + (embed ? 3 : 2)
			const end = line.indexOf(']]', start)
			if (end !== -1) {
				const inner = line.slice(start, end)
				if (inner.trim() !== '' && !inner.includes('[[')) {
					tokens.push({ embed, raw: inner })
					result += `${TOKEN_START}${tokens.length - 1}${TOKEN_END}`
					i = end + 2
					continue
				}
			}
		}
		result += ch
		i++
	}
	return [result, inComment]
}
