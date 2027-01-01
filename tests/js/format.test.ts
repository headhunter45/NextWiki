/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { EditorSelection, EditorState } from '@codemirror/state'
import { describe, expect, it } from 'vitest'
import { type FormatAction, formatSpec } from '../../src/editor/format.ts'

function apply(doc: string, from: number, to: number, action: FormatAction) {
	const state = EditorState.create({ doc, selection: EditorSelection.range(from, to), extensions: EditorState.allowMultipleSelections.of(true) })
	const next = state.update(formatSpec(state, action)).state
	const { from: a, to: b } = next.selection.main
	return { doc: next.doc.toString(), selected: next.sliceDoc(a, b), cursor: a }
}

describe('phone format bar', () => {
	it('wraps the selection in bold and unwraps it again', () => {
		const once = apply('make this bold', 5, 9, 'bold')
		expect(once).toMatchObject({ doc: 'make **this** bold', selected: 'this' })
		expect(apply(once.doc, 7, 11, 'bold').doc).toBe('make this bold')
	})

	it('inserts a selected placeholder with nothing selected', () => {
		expect(apply('x ', 2, 2, 'italic')).toMatchObject({ doc: 'x *italic text*', selected: 'italic text' })
	})

	it('opens a page link with the cursor inside', () => {
		expect(apply('see ', 4, 4, 'link')).toMatchObject({ doc: 'see [[]]', cursor: 6 })
		expect(apply('see Home', 4, 8, 'link').doc).toBe('see [[Home]]')
	})

	it('cycles heading levels on the line', () => {
		expect(apply('Title', 2, 2, 'heading').doc).toBe('# Title')
		expect(apply('## Title', 4, 4, 'heading').doc).toBe('### Title')
		expect(apply('### Title', 5, 5, 'heading').doc).toBe('Title')
	})

	it('toggles list and checklist markers on every selected line', () => {
		expect(apply('one\ntwo', 0, 7, 'list').doc).toBe('- one\n- two')
		expect(apply('- one\n- two', 0, 11, 'list').doc).toBe('one\ntwo')
		expect(apply('- one\n  two', 0, 11, 'task').doc).toBe('- [ ] one\n  - [ ] two')
	})
})
