/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import type { PageInfo, PendingChange } from '../../src/api.ts'
import { type ChangeItem, changeLines, idsBetween, visibleRange } from '../../src/changes.ts'

const labels: Record<PendingChange, string> = { edited: 'Edited', new: 'New', moved: 'Moved', deleted: 'Deleted' }
const item = (id: number, change: PendingChange): ChangeItem => ({ page: { id, path: `p${id}.md`, title: `P${id}` } as PageInfo, change })

describe('changeLines', () => {
	it('groups changes by kind in a fixed order, each under a heading', () => {
		const lines = changeLines([item(1, 'new'), item(2, 'edited'), item(3, 'new'), item(4, 'deleted')], labels)
		expect(lines.map((l) => (l.type === 'group' ? `#${l.kind}:${l.count}` : l.item.page.id))).toEqual(['#edited:1', 2, '#deleted:1', 4, '#new:2', 1, 3])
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
