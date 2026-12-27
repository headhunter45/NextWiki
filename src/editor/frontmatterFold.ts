/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { codeFolding, foldEffect, foldedRanges, foldService, unfoldEffect } from '@codemirror/language'
import type { EditorState, Extension } from '@codemirror/state'
import { Decoration, type DecorationSet, EditorView, ViewPlugin, type ViewUpdate, WidgetType } from '@codemirror/view'

const OPEN = /^---\s*$/
const CLOSE = /^(---|\.\.\.)\s*$/

/** The part of the frontmatter that folds away: from the end of the first --- line to the end of the closing one. */
export function frontmatterRange(state: EditorState): { from: number, to: number } | null {
	const doc = state.doc
	if (doc.lines < 2 || !OPEN.test(doc.line(1).text)) {
		return null
	}
	for (let i = 2; i <= doc.lines; i++) {
		const line = doc.line(i)
		if (CLOSE.test(line.text)) {
			return { from: doc.line(1).to, to: line.to }
		}
	}
	return null
}

export function isFrontmatterFolded(state: EditorState): boolean {
	const range = frontmatterRange(state)
	if (!range) {
		return false
	}
	let folded = false
	foldedRanges(state).between(range.from, range.from, (from) => {
		if (from === range.from) {
			folded = true
		}
	})
	return folded
}

/** Folds or unfolds the frontmatter. Does nothing when there is none or it's already that way. */
export function setFrontmatterFolded(view: EditorView, folded: boolean): void {
	const range = frontmatterRange(view.state)
	if (!range || isFrontmatterFolded(view.state) === folded) {
		return
	}
	view.dispatch({ effects: (folded ? foldEffect : unfoldEffect).of(range) })
}

class ToggleWidget extends WidgetType {
	constructor(readonly folded: boolean) {
		super()
	}

	eq(other: ToggleWidget) {
		return other.folded === this.folded
	}

	toDOM(view: EditorView) {
		const button = document.createElement('button')
		button.type = 'button'
		button.className = 'cm-nw-fm-toggle' + (this.folded ? ' is-folded' : '')
		button.setAttribute('aria-expanded', this.folded ? 'false' : 'true')
		button.setAttribute('aria-label', this.folded ? 'Show properties' : 'Hide properties')
		button.title = button.getAttribute('aria-label')!
		button.addEventListener('mousedown', (event) => event.preventDefault())
		button.addEventListener('click', (event) => {
			event.preventDefault()
			setFrontmatterFolded(view, !isFrontmatterFolded(view.state))
		})
		return button
	}

	ignoreEvent() {
		return true
	}
}

function toggleDecorations(state: EditorState): DecorationSet {
	if (!frontmatterRange(state)) {
		return Decoration.none
	}
	return Decoration.set([
		Decoration.widget({ widget: new ToggleWidget(isFrontmatterFolded(state)), side: -1 }).range(0),
	])
}

/**
 * A toggle in front of a page's frontmatter that folds it down to one line,
 * in live preview and the source view. onChange hears every fold and unfold.
 */
export function frontmatterFolding(onChange: (folded: boolean) => void): Extension {
	return [
		codeFolding({
			placeholderDOM(_view, onclick) {
				const button = document.createElement('button')
				button.type = 'button'
				button.className = 'cm-nw-fm-placeholder'
				button.textContent = 'Properties'
				button.addEventListener('click', onclick)
				return button
			},
		}),
		foldService.of((state, lineStart) => (lineStart === 0 ? frontmatterRange(state) : null)),
		ViewPlugin.fromClass(class {
			decorations: DecorationSet
			constructor(view: EditorView) {
				this.decorations = toggleDecorations(view.state)
			}

			update(update: ViewUpdate) {
				const before = isFrontmatterFolded(update.startState)
				const after = isFrontmatterFolded(update.state)
				if (update.docChanged || before !== after) {
					this.decorations = toggleDecorations(update.state)
				}
				const foldChanged = update.transactions.some((tr) => tr.effects.some((e) => e.is(foldEffect) || e.is(unfoldEffect)))
				if (foldChanged && before !== after) {
					onChange(after)
				}
			}
		}, { decorations: (plugin) => plugin.decorations }),
	]
}
