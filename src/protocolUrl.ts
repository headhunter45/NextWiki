/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Splits `obsidian://name?a=1&b=2` into the handler name and its parameters. */
export function parseProtocolUrl(url: string): { name: string, params: Record<string, string> } | null {
	const match = /^obsidian:\/\/([^/?#]+)\/?(?:\?([^#]*))?/i.exec(url)
	if (!match) {
		return null
	}
	const params: Record<string, string> = {}
	for (const [key, value] of new URLSearchParams(match[2] ?? '')) {
		params[key] = value
	}
	return { name: decodeURIComponent(match[1]), params }
}
