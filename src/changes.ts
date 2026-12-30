/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Helpers for the Changes to publish list, kept apart from the view so they
 * can be tested and stay cheap with thousands of pending changes.
 */

import type { PageInfo, PendingChange } from './api.ts'

export interface ChangeItem {
	page: PageInfo
	change: PendingChange
}

/** One line of the list: a group heading or a change. */
export type ChangeLine =
	| { type: 'group', key: string, kind: PendingChange, label: string, count: number }
	| { type: 'item', key: string, item: ChangeItem }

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
