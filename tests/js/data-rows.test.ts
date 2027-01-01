/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('../../src/api.ts', () => ({
	api: {
		fileText: vi.fn(async () => 'id,status\n1,todo\n2,done\n'),
		addDataRow: vi.fn(async () => ({ added: 1 })),
		updateDataRows: vi.fn(async () => ({ updated: 2 })),
	},
}))

const { api } = await import('../../src/api.ts')
const { makeHelpers } = await import('../../src/plugins.ts')

function helpers(canWrite: boolean) {
	const written: string[] = []
	const h = makeHelpers(1, canWrite, {
		pages: () => [],
		loadNote: async () => null,
		notify: () => undefined,
		refresh: () => undefined,
		renderContext: () => ({}) as never,
		onDataWritten: (path) => written.push(path),
	})
	return { h, written }
}

describe('plugin data rows', () => {
	it('reads rows from the working copy', async () => {
		const { h } = helpers(false)
		expect(await h.readRows('data/items.csv')).toEqual([{ id: 1, status: 'todo' }, { id: 2, status: 'done' }])
	})

	it('adds and updates rows for editors, and drops cached rows', async () => {
		const { h, written } = helpers(true)
		await h.addRow('data/items.csv', { id: 3 }, { message: 'Attempt 3' })
		expect(api.addDataRow).toHaveBeenCalledWith(1, 'data/items.csv', { id: 3 }, '', 'Attempt 3')
		expect(await h.updateRows('data/game.json', { field: 'id', value: 1 }, { status: 'done' }, { pointer: 'items' })).toBe(2)
		expect(api.updateDataRows).toHaveBeenCalledWith(1, 'data/game.json', 'id', 1, { status: 'done' }, 'items', undefined)
		expect(written).toEqual(['data/items.csv', 'data/game.json'])
	})

	it('refuses writes for readers', async () => {
		const { h } = helpers(false)
		await expect(h.addRow('a.csv', { id: 1 })).rejects.toThrow()
		await expect(h.updateRows('a.csv', { field: 'id', value: 1 }, { x: 1 })).rejects.toThrow()
	})
})
