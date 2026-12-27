/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Obsidian-style link resolution. Mirrors lib/Util/LinkResolver.php: a path
 * relative to the linking note, then an exact path from the vault root, then
 * the shortest path whose end matches the target. Case-insensitive; a target
 * without an extension also matches `.md`.
 */

export interface LinkTarget {
	/** File part of the target, e.g. `Onboarding` or `img/a.png`. */
	file: string
	/** Heading after `#`, without the `#`. */
	heading?: string
	/** Block id after `#^`, without the `^`. */
	block?: string
	/** Text after `|` (alias, or image size). */
	alias?: string
}

export function parseTarget(raw: string): LinkTarget {
	const text = raw.replace(/\\\|/g, '|')
	const pipe = text.indexOf('|')
	const main = pipe === -1 ? text : text.slice(0, pipe)
	const alias = pipe === -1 ? undefined : text.slice(pipe + 1).trim()
	const hash = main.indexOf('#')
	const file = (hash === -1 ? main : main.slice(0, hash)).trim()
	const target: LinkTarget = { file }
	if (alias !== undefined && alias !== '') {
		target.alias = alias
	}
	if (hash !== -1) {
		const fragment = main.slice(hash + 1).trim()
		if (fragment.startsWith('^')) {
			target.block = fragment.slice(1)
		} else if (fragment !== '') {
			// Obsidian allows Note#Heading#Subheading; the last part is the target.
			const parts = fragment.split('#').filter(Boolean)
			target.heading = parts[parts.length - 1]
		}
	}
	return target
}

export function dirname(path: string): string {
	const i = path.lastIndexOf('/')
	return i === -1 ? '' : path.slice(0, i)
}

export function basename(path: string): string {
	const i = path.lastIndexOf('/')
	return i === -1 ? path : path.slice(i + 1)
}

export function pageName(path: string): string {
	return basename(path).replace(/\.md$/i, '')
}

export function isMarkdown(path: string): boolean {
	return /\.md$/i.test(path)
}

export function normalize(path: string): string | null {
	const parts: string[] = []
	for (const segment of path.replace(/\\/g, '/').split('/')) {
		if (segment === '' || segment === '.') {
			continue
		}
		if (segment === '..') {
			if (parts.length === 0) {
				return null
			}
			parts.pop()
			continue
		}
		parts.push(segment)
	}
	return parts.join('/')
}

export class LinkResolver {
	private byPath = new Map<string, string>()
	private byName = new Map<string, string[]>()

	constructor(paths: Iterable<string>) {
		for (const path of paths) {
			this.byPath.set(path.toLowerCase(), path)
			const name = basename(path).toLowerCase()
			const list = this.byName.get(name)
			if (list) {
				list.push(path)
			} else {
				this.byName.set(name, [path])
			}
		}
	}

	has(path: string): boolean {
		return this.byPath.has(path.toLowerCase())
	}

	resolve(file: string, fromPath = ''): string | null {
		let target = file.trim().replace(/\\/g, '/').replace(/^\/+/, '')
		if (target === '') {
			return null
		}
		try {
			target = decodeURIComponent(target)
		} catch {
			// Not percent-encoded.
		}
		const candidates = /\.[A-Za-z0-9]{1,8}$/.test(basename(target)) ? [target] : [`${target}.md`, target]
		for (const candidate of candidates) {
			const dir = dirname(fromPath)
			if (dir !== '') {
				const relative = normalize(`${dir}/${candidate}`)
				const hit = relative === null ? undefined : this.byPath.get(relative.toLowerCase())
				if (hit) {
					return hit
				}
			}
			const exact = this.byPath.get(candidate.toLowerCase())
			if (exact) {
				return exact
			}
			const suffix = `/${candidate.toLowerCase()}`
			const matches = (this.byName.get(basename(candidate).toLowerCase()) ?? [])
				.filter((path) => `/${path.toLowerCase()}`.endsWith(suffix))
			if (matches.length > 0) {
				matches.sort((a, b) => {
					const depth = a.split('/').length - b.split('/').length
					if (depth !== 0) {
						return depth
					}
					if (a.length !== b.length) {
						return a.length - b.length
					}
					return a < b ? -1 : a > b ? 1 : 0
				})
				return matches[0]
			}
		}
		return null
	}
}
