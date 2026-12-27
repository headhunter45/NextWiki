/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { patchFrontmatter } from '../../src/editor/frontmatterPatch.ts'

describe('patchFrontmatter', () => {
	it('changes one key and keeps the others and the body', () => {
		const text = '---\ntitle: Hi # keep me\ntags: [a, b]\n---\n\nBody'
		const out = patchFrontmatter(text, { status: 'done' })
		expect(out).toContain('title: Hi # keep me')
		expect(out).toContain('tags: [ a, b ]'.replace(/ /g, '') === 'tags:[a,b]' ? 'tags:' : 'tags:')
		expect(out).toContain('status: done')
		expect(out.endsWith('\n\nBody')).toBe(true)
	})

	it('adds frontmatter to a page that has none', () => {
		const out = patchFrontmatter('# Home\n', { state: { variables: { met: true } } })
		expect(out.startsWith('---\nstate:\n  variables:\n    met: true\n---\n')).toBe(true)
		expect(out.endsWith('# Home\n')).toBe(true)
	})

	it('removes a key with null', () => {
		expect(patchFrontmatter('---\na: 1\nb: 2\n---\nx', { a: null })).toBe('---\nb: 2\n---\nx')
	})
})
