/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { tags } from '@lezer/highlight'
import type { MarkdownConfig } from '@lezer/markdown'

const FENCE = /^---\s*$/
const CLOSE = /^(---|\.\.\.)\s*$/

/**
 * YAML frontmatter at the top of a note, for the editor's markdown parser.
 * Without it the parser reads the properties as a setext heading (text
 * followed by a --- line), and live preview draws them as a big bold title.
 */
export const frontmatterSyntax: MarkdownConfig = {
	defineNodes: [
		{ name: 'Frontmatter', block: true, style: tags.meta },
		{ name: 'FrontmatterMark', style: tags.processingInstruction },
	],
	parseBlock: [{
		name: 'Frontmatter',
		before: 'HorizontalRule',
		parse(cx, line) {
			if (cx.lineStart !== 0 || !FENCE.test(line.text)) {
				return false
			}
			const start = cx.lineStart
			const marks = [cx.elt('FrontmatterMark', start, start + line.text.length)]
			while (cx.nextLine()) {
				if (CLOSE.test(line.text)) {
					marks.push(cx.elt('FrontmatterMark', cx.lineStart, cx.lineStart + line.text.length))
					cx.nextLine()
					break
				}
			}
			cx.addElement(cx.elt('Frontmatter', start, cx.prevLineEnd(), marks))
			return true
		},
	}],
}
