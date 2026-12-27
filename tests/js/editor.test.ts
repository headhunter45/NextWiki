/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { noteBlocks, noteHeadings } from '../../src/editor/links.ts'
import { parseProtocolUrl } from '../../src/protocolUrl.ts'

describe('editor link helpers', () => {
	it('finds headings outside code and frontmatter', () => {
		const md = '---\ntitle: x\n---\n# One\ntext\n```\n# not a heading\n```\n## Two ##\n'
		expect(noteHeadings(md)).toEqual(['One', 'Two'])
	})

	it('finds block ids', () => {
		expect(noteBlocks('Get a laptop. ^laptop\nNo id\n- item ^item-2\n')).toEqual([
			{ id: 'laptop', text: 'Get a laptop.' },
			{ id: 'item-2', text: '- item' },
		])
	})
})

describe('obsidian:// links', () => {
	it('splits the handler name and parameters', () => {
		expect(parseProtocolUrl('obsidian://planb-asset?op=approve&asset=tree&attempt=a%202')).toEqual({
			name: 'planb-asset',
			params: { op: 'approve', asset: 'tree', attempt: 'a 2' },
		})
		expect(parseProtocolUrl('https://example.com')).toBeNull()
	})
})
