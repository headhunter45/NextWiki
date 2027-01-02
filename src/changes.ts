/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Helpers for the Changes to publish list, kept apart from the view so they
 * can be tested and stay cheap with thousands of pending changes.
 */

import type { PageInfo, PendingChange, Revision } from './api.ts'

export interface ChangeItem {
	page: PageInfo
	change: PendingChange
	/** Where the page's newest version came from. */
	source?: Revision['source'] | null
}

/** One line of the list: a group heading, a folder or a change. */
export type ChangeLine =
	| { type: 'group', key: string, kind: PendingChange, label: string, count: number }
	| { type: 'folder', key: string, folder: ChangeFolder, depth: number, expanded: boolean }
	| { type: 'item', key: string, item: ChangeItem, depth?: number }

/** A folder in the tree view, with every change at any depth below it. */
export interface ChangeFolder {
	path: string
	name: string
	folders: ChangeFolder[]
	items: ChangeItem[]
	/** Page ids of every change in this folder and the folders below it. */
	ids: number[]
}

export const GROUP_ORDER: PendingChange[] = ['edited', 'moved', 'deleted', 'new']

/** Groups the changes by kind, in GROUP_ORDER, as one flat list of lines. */
export function changeLines(items: ChangeItem[], labels: Record<PendingChange, string>): ChangeLine[] {
	const byKind = new Map<PendingChange, ChangeItem[]>()
	for (const item of items) {
		const list = byKind.get(item.change)
		if (list) {
			list.push(item)
		} else {
			byKind.set(item.change, [item])
		}
	}
	const lines: ChangeLine[] = []
	for (const kind of GROUP_ORDER) {
		const list = byKind.get(kind)
		if (!list?.length) {
			continue
		}
		lines.push({ type: 'group', key: `group-${kind}`, kind, label: labels[kind], count: list.length })
		for (const item of list) {
			lines.push({ type: 'item', key: `page-${item.page.id}`, item })
		}
	}
	return lines
}

/**
 * The lines to draw for a scroll position, with some extra above and below
 * so fast scrolling doesn't show gaps. Every line has the same height.
 */
export function visibleRange(scrollTop: number, viewport: number, lineHeight: number, count: number, overscan = 10): { start: number, end: number } {
	if (count === 0 || lineHeight <= 0) {
		return { start: 0, end: 0 }
	}
	const first = Math.floor(Math.max(0, scrollTop) / lineHeight)
	const shown = Math.ceil(Math.max(0, viewport) / lineHeight) + 1
	// Scrolled past the end, as after rows were removed: show the last lines.
	const end = Math.min(count, first + shown + overscan)
	const start = Math.min(Math.max(0, first - overscan), Math.max(0, end - shown - overscan))
	return { start, end }
}

/** Page ids of the changes between two lines, inclusive, in either order. */
export function idsBetween(lines: ChangeLine[], from: number, to: number): number[] {
	const [a, b] = from <= to ? [from, to] : [to, from]
	const ids: number[] = []
	for (let i = Math.max(0, a); i <= Math.min(lines.length - 1, b); i++) {
		const line = lines[i]
		if (line.type === 'item') {
			ids.push(line.item.page.id)
		}
	}
	return ids
}

/** Builds the folder tree of the changes from their paths. */
export function changeTree(items: ChangeItem[]): ChangeFolder {
	const root: ChangeFolder = { path: '', name: '', folders: [], items: [], ids: [] }
	const byPath = new Map<string, ChangeFolder>([['', root]])
	const folderFor = (path: string): ChangeFolder => {
		const found = byPath.get(path)
		if (found) {
			return found
		}
		const cut = path.lastIndexOf('/')
		const parent = folderFor(cut < 0 ? '' : path.slice(0, cut))
		const folder: ChangeFolder = { path, name: path.slice(cut + 1), folders: [], items: [], ids: [] }
		parent.folders.push(folder)
		byPath.set(path, folder)
		return folder
	}
	for (const item of items) {
		const cut = item.page.path.lastIndexOf('/')
		folderFor(cut < 0 ? '' : item.page.path.slice(0, cut)).items.push(item)
	}
	const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' })
	const finish = (folder: ChangeFolder): number[] => {
		folder.folders.sort((a, b) => collator.compare(a.name, b.name))
		folder.items.sort((a, b) => collator.compare(a.page.path, b.page.path))
		const ids = folder.items.map((i) => i.page.id)
		for (const child of folder.folders) {
			ids.push(...finish(child))
		}
		folder.ids = ids
		return ids
	}
	finish(root)
	return root
}

/**
 * The tree as lines: folders first, then the changes in them. A collapsed
 * folder's contents are left out, so they cost nothing to draw.
 */
export function treeLines(root: ChangeFolder, expanded: ReadonlySet<string>): ChangeLine[] {
	const lines: ChangeLine[] = []
	const walk = (folder: ChangeFolder, depth: number) => {
		for (const child of folder.folders) {
			const open = expanded.has(child.path)
			lines.push({ type: 'folder', key: `folder-${child.path}`, folder: child, depth, expanded: open })
			if (open) {
				walk(child, depth + 1)
			}
		}
		for (const item of folder.items) {
			lines.push({ type: 'item', key: `page-${item.page.id}`, item, depth })
		}
	}
	walk(root, 0)
	return lines
}

/** Every folder path in the tree, for expanding everything. */
export function folderPaths(root: ChangeFolder): string[] {
	const out: string[] = []
	const walk = (folder: ChangeFolder) => {
		for (const child of folder.folders) {
			out.push(child.path)
			walk(child)
		}
	}
	walk(root)
	return out
}

/** How many of the ids are selected: none, some or all. */
export function selectionState(ids: number[], selected: ReadonlySet<number>): 'none' | 'some' | 'all' {
	let count = 0
	for (const id of ids) {
		if (selected.has(id)) {
			count++
		}
	}
	return count === 0 ? 'none' : count === ids.length ? 'all' : 'some'
}
