/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { EditorSelection, type EditorState, type TransactionSpec } from '@codemirror/state'

/**
 * Markdown formatting for the phone toolbar, where typing `**` or `[[` on a
 * touch keyboard is slow. Each action returns a transaction for the current
 * state, so it can be tested without a view.
 */
export type FormatAction = 'bold' | 'italic' | 'heading' | 'list' | 'task' | 'link'

export function formatSpec(state: EditorState, action: FormatAction): TransactionSpec {
	switch (action) {
	case 'bold':
		return wrap(state, '**', 'bold text')
	case 'italic':
		return wrap(state, '*', 'italic text')
	case 'link':
		return wrapLink(state)
	case 'heading':
		return cycleHeading(state)
	case 'list':
		return togglePrefix(state, '- ', /^(\s*)(- \[[ xX]\] |[-*+] )/)
	case 'task':
		return togglePrefix(state, '- [ ] ', /^(\s*)(- \[[ xX]\] |[-*+] )/)
	}
}

/**
 * Wraps the selection in a marker, or removes it when the selection is
 * already wrapped. With nothing selected, inserts a selected placeholder.
 */
function wrap(state: EditorState, marker: string, placeholder: string): TransactionSpec {
	return state.changeByRange((range) => {
		const n = marker.length
		const before = state.sliceDoc(range.from - n, range.from)
		const after = state.sliceDoc(range.to, range.to + n)
		if (!range.empty && before === marker && after === marker) {
			return {
				changes: [{ from: range.from - n, to: range.from }, { from: range.to, to: range.to + n }],
				range: EditorSelection.range(range.from - n, range.to - n),
			}
		}
		const text = range.empty ? placeholder : state.sliceDoc(range.from, range.to)
		return {
			changes: { from: range.from, to: range.to, insert: marker + text + marker },
			range: EditorSelection.range(range.from + n, range.from + n + text.length),
		}
	})
}

/** `[[selection]]`, or `[[` with the cursor inside so link suggestions open. */
function wrapLink(state: EditorState): TransactionSpec {
	return state.changeByRange((range) => {
		const text = state.sliceDoc(range.from, range.to)
		if (range.empty) {
			return { changes: { from: range.from, insert: '[[]]' }, range: EditorSelection.cursor(range.from + 2) }
		}
		return {
			changes: { from: range.from, to: range.to, insert: `[[${text}]]` },
			range: EditorSelection.cursor(range.from + text.length + 4),
		}
	})
}

/** Plain text → `#` → `##` → `###` → plain text, on each selected line. */
function cycleHeading(state: EditorState): TransactionSpec {
	return state.changeByRange((range) => {
		const line = state.doc.lineAt(range.head)
		const match = /^(#{1,6}) /.exec(line.text)
		const level = match ? match[1].length : 0
		const next = level >= 3 ? '' : '#'.repeat(level + 1) + ' '
		const removed = match ? match[0].length : 0
		const delta = next.length - removed
		return {
			changes: { from: line.from, to: line.from + removed, insert: next },
			range: EditorSelection.range(Math.max(line.from, range.anchor + delta), Math.max(line.from, range.head + delta)),
		}
	})
}

/**
 * Adds a prefix to every selected line, or removes it when every line
 * already has it. Another list marker on a line is swapped for this one.
 */
function togglePrefix(state: EditorState, prefix: string, marker: RegExp): TransactionSpec {
	const lines = new Map<number, { from: number, text: string }>()
	for (const range of state.selection.ranges) {
		const first = state.doc.lineAt(range.from).number
		const last = state.doc.lineAt(range.to).number
		for (let n = first; n <= last; n++) {
			const line = state.doc.line(n)
			lines.set(n, { from: line.from, text: line.text })
		}
	}
	const all = [...lines.values()]
	const has = (text: string) => {
		const m = marker.exec(text)
		return m !== null && m[2] === prefix
	}
	const removing = all.every((line) => has(line.text))
	const changes = all.map((line) => {
		const m = marker.exec(line.text)
		const indent = m ? m[1].length : (/^\s*/.exec(line.text)?.[0].length ?? 0)
		const existing = m ? m[2].length : 0
		return { from: line.from + indent, to: line.from + indent + existing, insert: removing ? '' : prefix }
	})
	return { changes, selection: state.selection.map(state.changes(changes)) }
}
