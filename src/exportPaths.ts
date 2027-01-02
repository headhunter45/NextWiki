/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Where a page goes in the export: `Folder/Page/index.html`, or its
 * permalink's folder when it has one, and the home page at the top.
 */
export function outFile(path: string, homePage: string | null, address?: string): string {
	return path === homePage ? 'index.html' : `${(address ?? path).replace(/\.md$/i, '')}/index.html`
}

/** A relative URL from one exported file to another path in the export. */
export function relativeUrl(fromFile: string, toPath: string): string {
	const from = fromFile.split('/').slice(0, -1)
	const to = toPath.split('/')
	let common = 0
	while (common < from.length && common < to.length - 1 && from[common] === to[common]) {
		common++
	}
	const up = from.length - common
	const rest = to.slice(common).map(encodeURIComponent).join('/')
	return (up ? '../'.repeat(up) : './') + rest
}

/** The URL of a page's folder (ending in `/`), relative to another exported file. */
export function pageLink(fromFile: string, toPath: string, homePage: string | null, fragment?: string, address?: string): string {
	const url = relativeUrl(fromFile, outFile(toPath, homePage, address)).replace(/index\.html$/, '')
	return (url === '' ? './' : url) + (fragment ? `#${fragment}` : '')
}
