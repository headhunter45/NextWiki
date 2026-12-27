/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { markdown, markdownLanguage } from '@codemirror/lang-markdown'
import { ensureSyntaxTree } from '@codemirror/language'
import { EditorSelection, EditorState } from '@codemirror/state'
import type { EditorView } from '@codemirror/view'
import { describe, expect, it } from 'vitest'
import { frontmatterSyntax } from '../../src/editor/frontmatterSyntax.ts'
import { buildDecorations } from '../../src/editor/livePreview.ts'

function decorate(doc: string, cursor: number) {
	const state = EditorState.create({ doc, extensions: [markdown({ base: markdownLanguage, extensions: [frontmatterSyntax] })], selection: EditorSelection.cursor(cursor) })
	ensureSyntaxTree(state, doc.length, 5000)
	const view = { state, visibleRanges: [{ from: 0, to: doc.length }] } as unknown as EditorView
	const set = buildDecorations(view, { resolve: (t) => (t === 'Known' ? 'Known.md' : t === 'pic.png' ? 'pic.png' : null), fileUrl: (p) => `/f/${p}` })
	const out: Array<{ from: number, to: number, cls?: string, widget?: string }> = []
	set.between(0, doc.length, (from, to, value) => {
		const spec = value.spec as { class?: string, widget?: { constructor: { name: string } } }
		out.push({ from, to, cls: spec.class, widget: spec.widget?.constructor.name })
	})
	return out
}

describe('live preview', () => {
	it('hides markup away from the cursor and keeps it on the cursor line', () => {
		const doc = '# Title\n\nSome **bold** and [[Known|a link]] and [[Missing]].\n\nlast line'
		const away = decorate(doc, doc.length)
		// "# " hidden, heading styled, bold marks hidden, two link widgets.
		expect(away.some((d) => d.from === 0 && d.to === 2 && !d.cls && !d.widget)).toBe(true)
		expect(away.some((d) => d.cls === 'cm-nw-h1')).toBe(true)
		expect(away.filter((d) => d.widget === 'LinkWidget')).toHaveLength(2)

		const onLine = decorate(doc, 12)
		expect(onLine.some((d) => d.widget === 'LinkWidget')).toBe(false)
		expect(onLine.some((d) => d.cls === 'cm-nw-strong')).toBe(true)
	})

	it('shows embedded images as images', () => {
		const doc = 'Text\n\n![[pic.png|200]]\n\nend'
		expect(decorate(doc, 0).some((d) => d.widget === 'ImageWidget')).toBe(true)
	})

	it('treats only [text](url) and [text][ref] as links, so plugin syntax keeps its own look', () => {
		const doc = 'A [site](https://example.com) and :color[Hello]{color=yellow}.\n\nend'
		const out = decorate(doc, doc.length)
		const links = out.filter((d) => d.cls === 'cm-nw-link')
		expect(links).toHaveLength(1)
		expect(doc.slice(links[0].from, links[0].to)).toBe('site')
	})

	it('leaves frontmatter as plain text instead of a heading', () => {
		const doc = '---\nstate:\n  variables:\n    met: true\n---\n\nText\n'
		const out = decorate(doc, doc.length)
		expect(out.some((d) => d.cls?.startsWith('cm-nw-h'))).toBe(false)
		expect(out.filter((d) => d.from < 40 && !d.cls && !d.widget)).toHaveLength(0)
	})
})
