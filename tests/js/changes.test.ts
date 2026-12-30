/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import type { PageInfo, PendingChange } from '../../src/api.ts'
import { type ChangeItem, changeLines, changeTree, folderPaths, idsBetween, selectionState, treeLines, visibleRange } from '../../src/changes.ts'

const labels: Record<PendingChange, string> = { edited: 'Edited', new: 'New', moved: 'Moved', deleted: 'Deleted' }
const item = (id: number, change: PendingChange, path = `p${id}.md`): ChangeItem => ({ page: { id, path, title: `P${id}` } as PageInfo, change })

describe('changeLines', () => {
	it('groups changes by kind in a fixed order, each under a heading', () => {
		const lines = changeLines([item(1, 'new'), item(2, 'edited'), item(3, 'new'), item(4, 'deleted')], labels)
		expect(lines.map((l) => (l.type === 'group' ? `#${l.kind}:${l.count}` : l.type === 'item' ? l.item.page.id : null))).toEqual(['#edited:1', 2, '#deleted:1', 4, '#new:2', 1, 3])
	})

	it('copes with thousands of changes quickly', () => {
		const many = Array.from({ length: 4000 }, (_, i) => item(i, i % 3 === 0 ? 'new' : 'edited'))
		const started = performance.now()
		const lines = changeLines(many, labels)
		expect(lines).toHaveLength(4002)
		expect(performance.now() - started).toBeLessThan(100)
	})
})

describe('visibleRange', () => {
	it('draws the lines in view plus some extra on each side', () => {
		expect(visibleRange(0, 400, 40, 4000, 10)).toEqual({ start: 0, end: 21 })
		expect(visibleRange(4000, 400, 40, 4000, 10)).toEqual({ start: 90, end: 121 })
	})

	it('stays inside the list', () => {
		// Scrolled far past the end of a 50-line list: the last lines, not an empty window.
		expect(visibleRange(1e9, 400, 40, 50, 10)).toEqual({ start: 29, end: 50 })
		expect(visibleRange(0, 400, 40, 0)).toEqual({ start: 0, end: 0 })
	})
})

describe('idsBetween', () => {
	it('returns the changes between two lines in either order, skipping headings', () => {
		const lines = changeLines([item(1, 'edited'), item(2, 'edited'), item(3, 'new')], labels)
		// Lines: #edited, 1, 2, #new, 3
		expect(idsBetween(lines, 1, 4)).toEqual([1, 2, 3])
		expect(idsBetween(lines, 4, 2)).toEqual([2, 3])
	})
})

describe('changeTree', () => {
	const items = [
		item(1, 'edited', 'Guides/Setup.md'),
		item(2, 'new', 'Guides/Advanced/Tuning.md'),
		item(3, 'deleted', 'Home.md'),
		item(4, 'edited', 'Guides/Advanced/Caching.md'),
		item(5, 'moved', 'Art/Logo.md'),
	]

	it('puts every change under its folders, with all the ids below each folder', () => {
		const root = changeTree(items)
		expect(root.folders.map((f) => f.name)).toEqual(['Art', 'Guides'])
		const guides = root.folders[1]
		expect(guides.items.map((i) => i.page.id)).toEqual([1])
		expect(guides.folders[0].path).toBe('Guides/Advanced')
		expect(guides.ids.sort()).toEqual([1, 2, 4])
		expect(root.ids.sort()).toEqual([1, 2, 3, 4, 5])
		expect(folderPaths(root)).toEqual(['Art', 'Guides', 'Guides/Advanced'])
	})

	it('leaves out what is inside collapsed folders', () => {
		const root = changeTree(items)
		const collapsed = treeLines(root, new Set())
		expect(collapsed.map((l) => l.key)).toEqual(['folder-Art', 'folder-Guides', 'page-3'])
		const open = treeLines(root, new Set(['Guides', 'Guides/Advanced']))
		expect(open.map((l) => l.key)).toEqual(['folder-Art', 'folder-Guides', 'folder-Guides/Advanced', 'page-4', 'page-2', 'page-1', 'page-3'])
		const depths = open.map((l) => (l.type === 'group' ? -1 : l.depth))
		expect(depths).toEqual([0, 0, 1, 2, 2, 1, 0])
	})

	it('builds a tree of 4000 changes quickly', () => {
		const many = Array.from({ length: 4000 }, (_, i) => item(i, 'edited', `F${i % 40}/G${i % 7}/page${i}.md`))
		const started = performance.now()
		const root = changeTree(many)
		treeLines(root, new Set(folderPaths(root)))
		expect(root.ids).toHaveLength(4000)
		expect(performance.now() - started).toBeLessThan(200)
	})
})

describe('selectionState', () => {
	it('tells none, some or all', () => {
		expect(selectionState([1, 2], new Set())).toBe('none')
		expect(selectionState([1, 2], new Set([2]))).toBe('some')
		expect(selectionState([1, 2], new Set([1, 2, 3]))).toBe('all')
	})
})
