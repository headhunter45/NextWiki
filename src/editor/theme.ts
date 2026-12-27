/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { EditorView } from '@codemirror/view'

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
