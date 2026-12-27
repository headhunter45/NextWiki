/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { parse as parseYaml } from 'yaml'

export interface SplitFrontmatter {
	raw: string | null
	body: string
	properties: Record<string, unknown>
	error?: string
}

/**
 * Splits YAML frontmatter from a note. Same rules as lib/Util/Frontmatter.php,
 * but parses the full YAML.
 */
export function splitFrontmatter(markdown: string): SplitFrontmatter {
	const text = markdown.startsWith('\uFEFF') ? markdown.slice(1) : markdown
	const open = text.match(/^---[ \t]*\r?\n/)
	if (!open) {
		return { raw: null, body: markdown, properties: {} }
	}
	const rest = text.slice(open[0].length)
	const close = rest.match(/^(---|\.\.\.)[ \t]*(\r?\n|$)/m)
	if (!close || close.index === undefined) {
		return { raw: null, body: markdown, properties: {} }
	}
	const raw = rest.slice(0, close.index).replace(/\r?\n$/, '')
	const body = rest.slice(close.index + close[0].length)
	return { raw, body, ...parseProperties(raw) }
}

export function parseProperties(raw: string | null | undefined): { properties: Record<string, unknown>, error?: string } {
	if (!raw || raw.trim() === '') {
		return { properties: {} }
	}
	try {
		const parsed = parseYaml(raw)
		if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
			return { properties: parsed as Record<string, unknown> }
		}
		return { properties: {} }
	} catch (e) {
		return { properties: {}, error: e instanceof Error ? e.message : String(e) }
	}
}
