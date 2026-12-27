/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { foldEffect, foldState, unfoldEffect } from '@codemirror/language'
import { EditorState } from '@codemirror/state'
import { describe, expect, it } from 'vitest'
import { frontmatterRange, isFrontmatterFolded } from '../../src/editor/frontmatterFold.ts'

describe('frontmatter folding', () => {
	const doc = '---\ntitle: Home\nstate:\n  met: true\n---\n\n# Home\n'

	it('finds the part of the frontmatter that folds away', () => {
		const state = EditorState.create({ doc })
		expect(frontmatterRange(state)).toEqual({ from: 3, to: doc.indexOf('\n\n# Home') })
	})

	it('finds nothing without frontmatter or without a closing line', () => {
		expect(frontmatterRange(EditorState.create({ doc: '# Home\n---\n' }))).toBeNull()
		expect(frontmatterRange(EditorState.create({ doc: '---\ntitle: x\n' }))).toBeNull()
	})

	it('knows when the frontmatter is folded', () => {
		let state = EditorState.create({ doc, extensions: [foldState] })
		const range = frontmatterRange(state)!
		expect(isFrontmatterFolded(state)).toBe(false)
		state = state.update({ effects: foldEffect.of(range) }).state
		expect(isFrontmatterFolded(state)).toBe(true)
		state = state.update({ effects: unfoldEffect.of(range) }).state
		expect(isFrontmatterFolded(state)).toBe(false)
	})
})
