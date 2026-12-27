/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * One renderer for every place a page is shown: the editor preview, the
 * reader, public pages and static export. Only the RenderContext differs.
 */

import type { Element, Root as HastRoot } from 'hast'
import type { Root } from 'mdast'
import { toHtml } from 'hast-util-to-html'
import { toString as hastToString } from 'hast-util-to-string'
import rehypeKatex from 'rehype-katex'
import rehypeRaw from 'rehype-raw'
import rehypeSanitize from 'rehype-sanitize'
import rehypeSlug from 'rehype-slug'
import remarkDirective from 'remark-directive'
import remarkFrontmatter from 'remark-frontmatter'
import remarkGfm from 'remark-gfm'
import remarkMath from 'remark-math'
import remarkParse from 'remark-parse'
import remarkRehype from 'remark-rehype'
import { unified } from 'unified'
import { visit } from 'unist-util-visit'
import { parse as parseYaml } from 'yaml'
import { ID_PREFIX, remarkObsidian } from './obsidian.ts'
import { TOKEN_PATTERN, preprocess } from './preprocess.ts'
import { LinkResolver } from './resolve.ts'
import { sanitizeSchema } from './sanitize.ts'
import type { Heading, RenderContext, RenderResult } from './types.ts'

export type { Heading, RenderContext, RenderResult, SectionPlugin } from './types.ts'
export { DirectiveRegistry, defaultDirectives, type DirectiveHandler, type DirectiveInput } from './directives.ts'
export { LinkResolver, parseTarget, pageName, isMarkdown, dirname, basename } from './resolve.ts'
export { splitFrontmatter } from './frontmatter.ts'

/**
 * Parses markdown into an mdast tree with all Obsidian transforms applied.
 * Used for the page itself and, recursively, for transcluded notes.
 */
async function toTree(source: string, ctx: RenderContext, depth: number, resolver: LinkResolver): Promise<Root> {
	const { markdown, tokens } = preprocess(source)
	const processor = unified()
		.use(remarkParse)
		.use(remarkFrontmatter, ['yaml'])
		.use(remarkGfm)
		.use(remarkMath)
		.use(remarkDirective)
		.use(remarkObsidian, {
			ctx,
			tokens,
			markdown,
			depth,
			resolver,
			loadTree: (md: string, d: number, path: string) => toTree(md, { ...ctx, path }, d, resolver),
		})
	const tree = processor.parse(markdown)
	return await processor.run(tree) as Root
}

export async function renderMarkdown(source: string, ctx: RenderContext): Promise<RenderResult> {
	const resolver = new LinkResolver(ctx.files)
	const tree = await toTree(source, ctx, 0, resolver)

	let frontmatter: Record<string, unknown> = {}
	let frontmatterError: string | undefined
	const first = tree.children[0]
	if (first && first.type === 'yaml') {
		try {
			const parsed = parseYaml(first.value)
			if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
				frontmatter = parsed as Record<string, unknown>
			}
		} catch (e) {
			frontmatterError = e instanceof Error ? e.message : String(e)
		}
		tree.children.shift()
	}

	const headings: Heading[] = []
	const processor = unified()
		.use(remarkRehype, { allowDangerousHtml: true })
		.use(rehypeRaw)
		.use(rehypeSlug)
		.use(() => (hast: HastRoot) => {
			visit(hast, 'element', (node: Element) => {
				const match = /^h([1-6])$/.exec(node.tagName)
				if (match && typeof node.properties?.id === 'string') {
					headings.push({ depth: Number(match[1]), text: hastToString(node), id: ID_PREFIX + node.properties.id })
				}
			})
		})
		.use(rehypeSanitize, sanitizeSchema)
		.use(rehypeKatex)
	const hast = await processor.run(tree as never) as HastRoot
	const html = toHtml(hast)

	return {
		// Tokens that ended up somewhere a link can't go (e.g. inside raw HTML).
		html: html.replace(TOKEN_PATTERN, '[[…]]'),
		frontmatter,
		frontmatterError,
		headings,
	}
}
