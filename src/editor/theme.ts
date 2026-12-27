/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { HighlightStyle } from '@codemirror/language'
import { EditorView } from '@codemirror/view'
import { tags } from '@lezer/highlight'

/**
 * Colors for the editor from Nextcloud's theme variables, so the cursor,
 * selection and search matches show in light and dark themes alike.
 * CodeMirror's own defaults draw a black cursor, which disappears on a dark
 * background.
 */
export const nextcloudEditorTheme = EditorView.theme({
	'.cm-content': {
		caretColor: 'var(--color-main-text)',
	},
	'.cm-cursor, .cm-dropCursor': {
		borderLeft: '2px solid var(--color-main-text)',
		marginLeft: '-1px',
	},
	'&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground, .cm-selectionBackground, .cm-content ::selection': {
		background: 'var(--color-primary-element-light, rgba(0, 130, 201, 0.25))',
	},
	'.cm-selectionMatch': {
		background: 'var(--color-primary-element-light-hover, rgba(0, 130, 201, 0.15))',
	},
	'.cm-activeLine': {
		background: 'transparent',
	},
	'.cm-tooltip': {
		background: 'var(--color-main-background)',
		color: 'var(--color-main-text)',
		border: '1px solid var(--color-border)',
	},
	'.cm-tooltip-autocomplete > ul > li[aria-selected]': {
		background: 'var(--color-primary-element)',
		color: 'var(--color-primary-element-text)',
	},
	'.cm-panels': {
		background: 'var(--color-background-dark)',
		color: 'var(--color-main-text)',
	},
})

/**
 * Markdown highlighting for the editor, readable in light and dark themes.
 * CodeMirror's default style paints link labels dark blue, which is nearly
 * black on a dark background and also overrides colors that plugins give
 * the text inside `[...]` (such as Plan B's `:color[...]`). Here link text
 * keeps the surrounding color, and markup is drawn in Nextcloud's muted text
 * color.
 */
export const nextcloudHighlightStyle = HighlightStyle.define([
	{ tag: tags.heading, fontWeight: 'bold' },
	{ tag: tags.heading1, fontSize: '1.6em' },
	{ tag: tags.heading2, fontSize: '1.4em' },
	{ tag: tags.heading3, fontSize: '1.2em' },
	{ tag: tags.emphasis, fontStyle: 'italic' },
	{ tag: tags.strong, fontWeight: 'bold' },
	{ tag: tags.strikethrough, textDecoration: 'line-through' },
	{ tag: [tags.processingInstruction, tags.meta, tags.contentSeparator], color: 'var(--color-text-maxcontrast)' },
	{ tag: tags.url, color: 'var(--color-text-maxcontrast)' },
	{ tag: tags.quote, color: 'var(--color-text-maxcontrast)', fontStyle: 'italic' },
	{ tag: tags.monospace, fontFamily: 'var(--font-face-monospace, monospace)' },
	{ tag: [tags.comment, tags.blockComment], color: 'var(--color-text-maxcontrast)', fontStyle: 'italic' },
	{ tag: tags.invalid, color: 'var(--color-error-text, var(--color-error))' },
])
