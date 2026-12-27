/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Live preview for the CodeMirror editor, like Obsidian's: the text stays
 * plain markdown, but away from the cursor the markup is hidden and links,
 * images and headings look the way they read. Nothing is converted, so the
 * file is saved exactly as typed.
 */

import { syntaxTree } from '@codemirror/language'
import { RangeSetBuilder, StateEffect, StateField, type EditorState, type Extension, type Range } from '@codemirror/state'
import { Decoration, type DecorationSet, EditorView, ViewPlugin, type ViewUpdate, WidgetType } from '@codemirror/view'

/** True while the editor is in live preview mode (Obsidian exposes the same field to plugins). */
export const setLivePreview = StateEffect.define<boolean>()
export const editorLivePreviewField = StateField.define<boolean>({
	create: () => true,
	update(value, tr) {
		for (const effect of tr.effects) {
			if (effect.is(setLivePreview)) {
				return effect.value
			}
		}
		return value
	},
})

export interface LivePreviewOptions {
	/** Resolves a wikilink target to a wiki path, or null when it doesn't exist. */
	resolve(target: string): string | null
	/** URL of an attachment, or null. */
	fileUrl(path: string): string | null
}

const IMAGE = /\.(png|jpe?g|gif|webp|avif|svg|bmp)$/i
const WIKILINK = /(!?)\[\[([^\]\n]+?)\]\]/g
const HIGHLIGHT = /==([^=\n]+)==/g

class LinkWidget extends WidgetType {
	constructor(private label: string, private missing: boolean) {
		super()
	}

	eq(other: LinkWidget): boolean {
		return other.label === this.label && other.missing === this.missing
	}

	toDOM(): HTMLElement {
		const span = document.createElement('span')
		span.className = `cm-nw-link${this.missing ? ' is-unresolved' : ''}`
		span.textContent = this.label
		return span
	}

	ignoreEvent(): boolean {
		return false
	}
}

class ImageWidget extends WidgetType {
	constructor(private url: string, private alt: string, private width: string | null) {
		super()
	}

	eq(other: ImageWidget): boolean {
		return other.url === this.url && other.width === this.width
	}

	toDOM(): HTMLElement {
		const img = document.createElement('img')
		img.className = 'cm-nw-image'
		img.src = this.url
		img.alt = this.alt
		if (this.width) {
			img.width = Number(this.width)
		}
		return img
	}
}

class EmbedWidget extends WidgetType {
	constructor(private label: string) {
		super()
	}

	eq(other: EmbedWidget): boolean {
		return other.label === this.label
	}

	toDOM(): HTMLElement {
		const span = document.createElement('span')
		span.className = 'cm-nw-embed'
		span.textContent = this.label
		return span
	}
}

const hidden = Decoration.replace({})
const headingLine = [1, 2, 3, 4, 5, 6].map((n) => Decoration.line({ class: `cm-nw-h${n}` }))
const strong = Decoration.mark({ class: 'cm-nw-strong' })
const em = Decoration.mark({ class: 'cm-nw-em' })
const codeMark = Decoration.mark({ class: 'cm-nw-code' })
const highlight = Decoration.mark({ class: 'cm-nw-highlight' })
const quoteLine = Decoration.line({ class: 'cm-nw-quote' })

/** Lines that hold the cursor or a selection: markup there stays visible. */
function activeLines(state: EditorState): Set<number> {
	const lines = new Set<number>()
	for (const range of state.selection.ranges) {
		const from = state.doc.lineAt(range.from).number
		const to = state.doc.lineAt(range.to).number
		for (let n = from; n <= to; n++) {
			lines.add(n)
		}
	}
	return lines
}

export function buildDecorations(view: EditorView, options: LivePreviewOptions): DecorationSet {
	const { state } = view
	const active = activeLines(state)
	const ranges: Array<Range<Decoration>> = []
	const lineOf = (pos: number) => state.doc.lineAt(pos).number

	for (const { from, to } of view.visibleRanges) {
		syntaxTree(state).iterate({
			from,
			to,
			enter: (node) => {
				const name = node.name
				const heading = /^ATXHeading(\d)$/.exec(name)
				if (heading) {
					ranges.push(headingLine[Number(heading[1]) - 1].range(state.doc.lineAt(node.from).from))
					return
				}
				if (name === 'FencedCode' || name === 'CodeBlock' || name === 'Frontmatter') {
					return false
				}
				if (name === 'Blockquote') {
					for (let pos = node.from; pos <= node.to;) {
						const line = state.doc.lineAt(pos)
						ranges.push(quoteLine.range(line.from))
						pos = line.to + 1
					}
				}
				if (name === 'StrongEmphasis') {
					ranges.push(strong.range(node.from, node.to))
				} else if (name === 'Emphasis') {
					ranges.push(em.range(node.from, node.to))
				} else if (name === 'InlineCode') {
					ranges.push(codeMark.range(node.from, node.to))
				}
				if (active.has(lineOf(node.from))) {
					return
				}
				if (name === 'HeaderMark') {
					// Hide "## " including the space after it.
					const end = Math.min(node.to + 1, state.doc.lineAt(node.from).to)
					ranges.push(hidden.range(node.from, end))
				} else if (name === 'EmphasisMark' || name === 'CodeMark' || name === 'StrikethroughMark' || name === 'QuoteMark') {
					if (node.to > node.from) {
						ranges.push(hidden.range(node.from, name === 'QuoteMark' ? Math.min(node.to + 1, state.doc.lineAt(node.from).to) : node.to))
					}
				} else if (name === 'Link') {
					// [text](url) or [text][ref]: hide everything but the text. A bare
					// [text] is left alone: on its own it isn't a link, and plugins use
					// brackets for their own syntax, such as :color[text]{...}.
					const marks = node.node.getChildren('LinkMark')
					const isLink = node.node.getChild('URL') !== null || node.node.getChild('LinkLabel') !== null
					if (isLink && marks.length >= 2) {
						ranges.push(hidden.range(node.from, marks[0].to))
						ranges.push(Decoration.mark({ class: 'cm-nw-link' }).range(marks[0].to, marks[1].from))
						ranges.push(hidden.range(marks[1].from, node.to))
					}
				}
			},
		})

		// Wikilinks, embeds and highlights are Obsidian syntax the markdown
		// parser doesn't know, so find them line by line.
		for (let pos = from; pos <= to;) {
			const line = state.doc.lineAt(pos)
			pos = line.to + 1
			if (active.has(line.number) || /^\s*(```|~~~)/.test(line.text)) {
				continue
			}
			for (const match of line.text.matchAll(WIKILINK)) {
				const start = line.from + (match.index ?? 0)
				const end = start + match[0].length
				const [target, alias] = match[2].split('|')
				const file = target.split('#')[0]
				const resolved = file ? options.resolve(file) : null
				if (match[1] === '!') {
					const url = resolved && IMAGE.test(resolved) ? options.fileUrl(resolved) : null
					if (url) {
						ranges.push(Decoration.replace({ widget: new ImageWidget(url, file, alias && /^\d+$/.test(alias) ? alias : null) }).range(start, end))
					} else {
						ranges.push(Decoration.replace({ widget: new EmbedWidget(alias || target) }).range(start, end))
					}
				} else {
					const label = alias || target.replace(/#\^?/, ' > ')
					ranges.push(Decoration.replace({ widget: new LinkWidget(label, file !== '' && resolved === null) }).range(start, end))
				}
			}
			for (const match of line.text.matchAll(HIGHLIGHT)) {
				const start = line.from + (match.index ?? 0)
				ranges.push(hidden.range(start, start + 2))
				ranges.push(highlight.range(start + 2, start + match[0].length - 2))
				ranges.push(hidden.range(start + match[0].length - 2, start + match[0].length))
			}
		}
	}

	ranges.sort((a, b) => a.from - b.from || a.value.startSide - b.value.startSide)
	const builder = new RangeSetBuilder<Decoration>()
	let lastReplaceEnd = -1
	for (const range of ranges) {
		const isReplace = (range.value.spec as { widget?: unknown }).widget !== undefined || range.value === hidden
		if (isReplace && range.from < lastReplaceEnd) {
			continue // overlapping replacements: keep the first
		}
		builder.add(range.from, range.to, range.value)
		if (isReplace) {
			lastReplaceEnd = range.to
		}
	}
	return builder.finish()
}

export function livePreview(options: LivePreviewOptions): Extension {
	const plugin = ViewPlugin.fromClass(class {
		decorations: DecorationSet

		constructor(view: EditorView) {
			this.decorations = view.state.field(editorLivePreviewField) ? buildDecorations(view, options) : Decoration.none
		}

		update(update: ViewUpdate) {
			const on = update.state.field(editorLivePreviewField)
			const toggled = on !== update.startState.field(editorLivePreviewField)
			if (!on) {
				this.decorations = Decoration.none
			} else if (toggled || update.docChanged || update.selectionSet || update.viewportChanged) {
				this.decorations = buildDecorations(update.view, options)
			}
		}
	}, { decorations: (v) => v.decorations })

	return [editorLivePreviewField, plugin, livePreviewTheme]
}

const livePreviewTheme = EditorView.baseTheme({
	'.cm-nw-h1': { fontSize: '1.6em', fontWeight: '700' },
	'.cm-nw-h2': { fontSize: '1.35em', fontWeight: '700' },
	'.cm-nw-h3': { fontSize: '1.2em', fontWeight: '600' },
	'.cm-nw-h4, .cm-nw-h5, .cm-nw-h6': { fontWeight: '600' },
	'.cm-nw-strong': { fontWeight: '700' },
	'.cm-nw-em': { fontStyle: 'italic' },
	'.cm-nw-code': { fontFamily: 'var(--font-face-monospace, monospace)', background: 'var(--color-background-dark)', borderRadius: '3px' },
	'.cm-nw-highlight': { background: 'var(--color-warning-hover, #fff3a0)' },
	'.cm-nw-link': { color: 'var(--color-primary-element)', textDecoration: 'underline', cursor: 'pointer' },
	'.cm-nw-link.is-unresolved': { opacity: '0.7', textDecorationStyle: 'dashed' },
	'.cm-nw-embed': { padding: '0 6px', border: '1px solid var(--color-border)', borderRadius: '4px', fontSize: '0.9em' },
	'.cm-nw-image': { maxWidth: '100%', verticalAlign: 'middle' },
	'.cm-nw-quote': { borderLeft: '3px solid var(--color-border-dark)', paddingLeft: '8px' },
})
