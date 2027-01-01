/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The remark plugin for Obsidian Flavored Markdown: wikilinks and embeds,
 * relative markdown links, callouts, block ids, highlights, tags, custom
 * code blocks and directives, and note transclusion.
 */

import type { Blockquote, Code, Image, Link, Nodes, Paragraph, PhrasingContent, Root, RootContent, Text } from 'mdast'
import type { ContainerDirective, LeafDirective, TextDirective } from 'mdast-util-directive'
import { slug } from 'github-slugger'
import { toHast } from 'mdast-util-to-hast'
import { toHtml } from 'hast-util-to-html'
import { SKIP, visit } from 'unist-util-visit'
import { DirectiveRegistry, defaultDirectives, escapeHtml } from './directives.ts'
import { TOKEN_PATTERN, type WikiToken } from './preprocess.ts'
import { LinkResolver, isMarkdown, pageName, parseTarget, type LinkTarget } from './resolve.ts'
import type { RenderContext } from './types.ts'
import { MODEL_EXT } from '../model/paths.ts'

const IMAGE_EXT = /\.(png|jpe?g|gif|webp|avif|svg|bmp)$/i
const AUDIO_EXT = /\.(mp3|wav|m4a|ogg|flac|3gp)$/i
const VIDEO_EXT = /\.(mp4|webm|ogv|mov|mkv)$/i
const SCHEME = /^[a-z][a-z0-9+.-]*:/i

/** Element id prefix added by the sanitizer to every id in rendered content. */
export const ID_PREFIX = 'user-content-'

export interface ObsidianOptions {
	ctx: RenderContext
	tokens: WikiToken[]
	/** The preprocessed markdown the tree was parsed from (for plugin sections). */
	markdown?: string
	depth: number
	resolver: LinkResolver
	/** Parses and transforms another note (for transclusion). */
	loadTree: (markdown: string, depth: number, path: string) => Promise<Root>
}

type AnyParent = { children: Nodes[] }

export function headingFragment(heading: string): string {
	return ID_PREFIX + slug(heading)
}

export function blockFragment(id: string): string {
	return `${ID_PREFIX}block-${id}`
}

function fragmentFor(target: LinkTarget): string | undefined {
	if (target.block) {
		return blockFragment(target.block)
	}
	if (target.heading) {
		return headingFragment(target.heading)
	}
	return undefined
}

function element(name: string, properties: Record<string, unknown>, children: Nodes[] = []): Nodes {
	// Custom mdast node that mdast-util-to-hast turns into the given element.
	return { type: 'nwElement', data: { hName: name, hProperties: properties }, children } as unknown as Nodes
}

function text(value: string): Text {
	return { type: 'text', value }
}

function plainText(node: Nodes): string {
	if ('value' in node && typeof node.value === 'string') {
		return node.value
	}
	if ('children' in node) {
		return (node.children as Nodes[]).map(plainText).join('')
	}
	return ''
}

/**
 * Replaces matches of `pattern` inside text nodes (outside links and code).
 */
function replaceText(tree: Root, pattern: RegExp, make: (match: RegExpExecArray) => Nodes[] | null): void {
	visit(tree, 'text', (node: Text, index, parent) => {
		if (!parent || index === undefined) {
			return
		}
		if (parent.type === 'link' || parent.type === 'linkReference') {
			return
		}
		const value = node.value
		pattern.lastIndex = 0
		const out: Nodes[] = []
		let last = 0
		let match: RegExpExecArray | null
		while ((match = pattern.exec(value)) !== null) {
			const replacement = make(match)
			if (replacement === null) {
				continue
			}
			if (match.index > last) {
				out.push(text(value.slice(last, match.index)))
			}
			out.push(...replacement)
			last = match.index + match[0].length
			if (match[0].length === 0) {
				pattern.lastIndex++
			}
		}
		if (out.length === 0) {
			return
		}
		if (last < value.length) {
			out.push(text(value.slice(last)))
		}
		;(parent as AnyParent).children.splice(index, 1, ...out)
		return [SKIP, index + out.length]
	})
}

export function remarkObsidian(options: ObsidianOptions) {
	const { ctx, tokens, depth, resolver, markdown } = options
	const directives = ctx.directives ?? defaultDirectives()
	const maxDepth = ctx.maxEmbedDepth ?? 3

	return async function transform(tree: Root): Promise<void> {
		const pending: Array<Promise<void>> = []

		// 0. Blocks that a plugin draws itself.
		if (ctx.sectionPlugins?.length && markdown !== undefined) {
			claimSections(tree, markdown, tokens, ctx)
		}

		// 1. Wikilinks and embeds.
		replaceText(tree, TOKEN_PATTERN, (match) => {
			const token = tokens[Number(match[1])]
			if (!token) {
				return null
			}
			return [token.embed ? embedNode(token.raw, pending) : wikilinkNode(token.raw)]
		})
		hoistBlockEmbeds(tree)

		// 2. Relative markdown links and images.
		visit(tree, (node) => {
			if (node.type === 'link') {
				resolveMarkdownLink(node as Link)
			} else if (node.type === 'image') {
				resolveMarkdownImage(node as Image)
			}
		})

		// 3. Callouts.
		visit(tree, 'blockquote', (node: Blockquote) => {
			calloutify(node)
		})

		// 4. Block ids (`text ^id`).
		applyBlockIds(tree)

		// 5. Highlights and tags.
		replaceText(tree, /==([^=\n](?:[^=\n]|=(?!=))*?)==/g, (m) => [element('mark', {}, [text(m[1])])])
		replaceText(tree, /(^|[\s(])#([\p{L}\p{N}_/-]*[\p{L}_/-][\p{L}\p{N}_/-]*)/gu, (m) => {
			const tag = m[2].replace(/\/+$/, '')
			const props = { className: ['tag'], dataTag: tag }
			const node = ctx.tagHref
				? ({ type: 'link', url: ctx.tagHref(tag), children: [text(`#${tag}`)], data: { hProperties: props } } as Link)
				: element('span', props, [text(`#${tag}`)])
			return m[1] ? [text(m[1]), node] : [node]
		})

		// 6. Custom code blocks and directives.
		applyDirectives(tree, directives)

		await Promise.all(pending)
	}

	function linkLabel(target: LinkTarget): string {
		if (target.alias) {
			return target.alias
		}
		const name = target.file ? pageName(target.file) : ''
		const fragment = target.heading ?? (target.block ? `^${target.block}` : '')
		if (name && fragment) {
			return `${name} > ${fragment}`
		}
		return name || fragment
	}

	function missing(label: string, file: string): Nodes {
		// No data-href here: on public pages the target of a missing link may be
		// the name of a private page.
		const props = { className: ['internal-link', 'is-unresolved'] }
		if (ctx.createHref && file && (!/\.[A-Za-z0-9]{1,8}$/.test(file) || isMarkdown(file))) {
			return { type: 'link', url: ctx.createHref(file), children: [text(label)], data: { hProperties: props } } as Link
		}
		return element('span', props, [text(label)])
	}

	function wikilinkNode(raw: string): Nodes {
		const target = parseTarget(raw)
		const label = linkLabel(target)
		if (target.file === '') {
			const fragment = fragmentFor(target)
			return { type: 'link', url: fragment ? `#${fragment}` : '#', children: [text(label)], data: { hProperties: { className: ['internal-link'] } } } as Link
		}
		const resolved = resolver.resolve(target.file, ctx.path)
		if (resolved === null) {
			return missing(label, target.file)
		}
		if (isMarkdown(resolved)) {
			return {
				type: 'link',
				url: ctx.pageHref(resolved, fragmentFor(target)),
				children: [text(label)],
				data: { hProperties: { className: ['internal-link'], dataHref: resolved } },
			} as Link
		}
		const url = ctx.fileUrl(resolved)
		if (url === null) {
			return missing(label, target.file)
		}
		return { type: 'link', url, children: [text(label)], data: { hProperties: { className: ['internal-link', 'file-link'], dataHref: resolved } } } as Link
	}

	function embedNode(raw: string, pending: Array<Promise<void>>): Nodes {
		const target = parseTarget(raw)
		const resolved = target.file === '' ? null : resolver.resolve(target.file, ctx.path)
		if (resolved === null) {
			return element('span', { className: ['nw-embed', 'is-unresolved'] }, [text(target.file || raw)])
		}
		if (isMarkdown(resolved)) {
			return noteEmbed(resolved, target, pending)
		}
		if (/\.base$/i.test(resolved)) {
			return element('div', { className: ['nw-base'], dataBasePath: resolved, dataBaseView: target.heading ?? '' })
		}
		const url = ctx.fileUrl(resolved)
		if (url === null) {
			return element('span', { className: ['nw-embed', 'is-unresolved'] }, [text(pageName(resolved))])
		}
		if (IMAGE_EXT.test(resolved)) {
			const props: Record<string, unknown> = {}
			const size = target.alias?.match(/^(\d+)(?:x(\d+))?$/)
			if (size) {
				props.width = size[1]
				if (size[2]) {
					props.height = size[2]
				}
			}
			const alt = size ? pageName(resolved) : (target.alias ?? pageName(resolved))
			return { type: 'image', url, alt, data: { hProperties: props } } as Image
		}
		if (MODEL_EXT.test(resolved)) {
			// The web UI draws the model here; elsewhere the link stays.
			return element('div', { className: ['nw-model'], dataPath: resolved }, [
				{ type: 'link', url, children: [text(target.alias ?? pageName(resolved))], data: { hProperties: { className: ['internal-link', 'file-link', 'nw-model-link'], dataHref: resolved } } } as Link,
			])
		}
		if (AUDIO_EXT.test(resolved)) {
			return element('audio', { controls: true, src: url })
		}
		if (VIDEO_EXT.test(resolved)) {
			return element('video', { controls: true, src: url })
		}
		return {
			type: 'link',
			url,
			children: [text(target.alias ?? pageName(resolved))],
			data: { hProperties: { className: ['internal-link', 'file-link', 'nw-file-embed'], dataHref: resolved } },
		} as Link
	}

	function noteEmbed(path: string, target: LinkTarget, pending: Array<Promise<void>>): Nodes {
		const title = target.heading ? `${pageName(path)} > ${target.heading}` : pageName(path)
		const header = element('div', { className: ['nw-embed-title'] }, [
			{ type: 'link', url: ctx.pageHref(path, fragmentFor(target)), children: [text(title)], data: { hProperties: { className: ['internal-link'] } } } as Link,
		])
		const container = element('div', { className: ['nw-embed'], dataEmbedPath: path }, [header]) as unknown as AnyParent
		if (depth >= maxDepth || !ctx.loadNote || path === ctx.path) {
			return container as unknown as Nodes
		}
		pending.push((async () => {
			const markdown = await ctx.loadNote!(path)
			if (markdown === null) {
				return
			}
			const sub = await options.loadTree(markdown, depth + 1, path)
			const nodes = section(sub.children.filter((n) => n.type !== 'yaml'), target)
			container.children.push(...(nodes as Nodes[]))
		})().catch(() => undefined))
		return container as unknown as Nodes
	}

	function resolveMarkdownLink(node: Link): void {
		const url = node.url
		if (url === '' || SCHEME.test(url) || url.startsWith('#') || url.startsWith('/') || url.startsWith('?')) {
			return
		}
		const hash = url.indexOf('#')
		const file = hash === -1 ? url : url.slice(0, hash)
		const fragment = hash === -1 ? undefined : url.slice(hash + 1)
		const resolved = resolver.resolve(file, ctx.path)
		const props = (node.data ??= {}).hProperties ??= {}
		if (resolved === null) {
			const replacement = missing(plainText(node), file) as unknown as Link
			Object.assign(node, { type: replacement.type, url: (replacement as Link).url ?? '', data: replacement.data })
			return
		}
		if (isMarkdown(resolved)) {
			node.url = ctx.pageHref(resolved, fragment ? (fragment.startsWith('^') ? blockFragment(fragment.slice(1)) : headingFragment(decodeURIComponent(fragment))) : undefined)
			props.className = ['internal-link']
		} else {
			const fileUrl = ctx.fileUrl(resolved)
			if (fileUrl === null) {
				const replacement = missing(plainText(node), file)
				Object.assign(node, { type: replacement.type, data: (replacement as Link).data })
				return
			}
			node.url = fileUrl
			props.className = ['internal-link', 'file-link']
		}
		props.dataHref = resolved
	}

	function resolveMarkdownImage(node: Image): void {
		const url = node.url
		if (url === '' || SCHEME.test(url) || url.startsWith('/') || url.startsWith('data:')) {
			return
		}
		const resolved = resolver.resolve(url.split('#')[0], ctx.path)
		const fileUrl = resolved === null ? null : ctx.fileUrl(resolved)
		if (fileUrl === null) {
			const replacement = element('span', { className: ['nw-embed', 'is-unresolved'] }, [text(node.alt || url)])
			Object.assign(node, replacement)
			return
		}
		node.url = fileUrl
	}
}

/**
 * Moves note embeds that stand alone in a paragraph out of it, so block
 * content doesn't end up inside a `<p>`.
 */
function hoistBlockEmbeds(tree: Root): void {
	visit(tree, 'paragraph', (node: Paragraph, index, parent) => {
		if (!parent || index === undefined) {
			return
		}
		const meaningful = node.children.filter((c) => !(c.type === 'text' && c.value.trim() === '') && c.type !== 'break')
		const isBlock = (c: Nodes) => c.type === ('nwElement' as string) && ['div', 'audio', 'video'].includes(String((c.data as { hName?: string })?.hName))
		if (meaningful.length > 0 && meaningful.every((c) => isBlock(c as Nodes))) {
			;(parent as AnyParent).children.splice(index, 1, ...(meaningful as Nodes[]))
			return [SKIP, index + meaningful.length]
		}
	})
}

/**
 * The part of a transcluded note a link points at: a heading's section or a
 * single block. The whole note when the link has neither.
 */
function section(nodes: RootContent[], target: LinkTarget): RootContent[] {
	if (target.block) {
		const block = findBlock(nodes, target.block)
		return block ? [block] : []
	}
	if (target.heading) {
		const wanted = slug(target.heading)
		const start = nodes.findIndex((n) => n.type === 'heading' && slug(plainText(n as Nodes)) === wanted)
		if (start === -1) {
			return []
		}
		const level = (nodes[start] as { depth: number }).depth
		let end = start + 1
		while (end < nodes.length && !(nodes[end].type === 'heading' && (nodes[end] as { depth: number }).depth <= level)) {
			end++
		}
		return nodes.slice(start, end)
	}
	return nodes
}

function findBlock(nodes: RootContent[], id: string): RootContent | null {
	const wanted = `block-${id}`
	let found: RootContent | null = null
	for (const node of nodes) {
		visit(node as Nodes, (child) => {
			const props = (child.data as { hProperties?: { id?: string } } | undefined)?.hProperties
			if (props?.id === wanted && found === null) {
				found = child as RootContent
			}
		})
		if (found) {
			break
		}
	}
	return found
}

const CALLOUT = /^\[!([\w-]+)\]([+-]?)[ \t]*/

function calloutify(node: Blockquote): void {
	const first = node.children[0]
	if (!first || first.type !== 'paragraph') {
		return
	}
	const head = first.children[0]
	if (!head || head.type !== 'text') {
		return
	}
	const match = head.value.match(CALLOUT)
	if (!match) {
		return
	}
	const type = match[1].toLowerCase()
	const fold = match[2]

	// The title is everything on the first line after the marker.
	const titleNodes: PhrasingContent[] = []
	const bodyNodes: PhrasingContent[] = []
	let inTitle = true
	const rest = head.value.slice(match[0].length)
	const queue: PhrasingContent[] = [text(rest), ...first.children.slice(1)]
	for (const child of queue) {
		if (!inTitle) {
			bodyNodes.push(child)
			continue
		}
		if (child.type === 'break') {
			inTitle = false
			continue
		}
		if (child.type === 'text' && child.value.includes('\n')) {
			const nl = child.value.indexOf('\n')
			if (nl > 0) {
				titleNodes.push(text(child.value.slice(0, nl)))
			}
			const after = child.value.slice(nl + 1)
			if (after !== '') {
				bodyNodes.push(text(after))
			}
			inTitle = false
			continue
		}
		titleNodes.push(child)
	}
	const titleHasText = titleNodes.some((n) => plainText(n as Nodes).trim() !== '')
	const title = titleHasText ? titleNodes : [text(type.charAt(0).toUpperCase() + type.slice(1))]
	const content: Nodes[] = []
	if (bodyNodes.some((n) => plainText(n as Nodes).trim() !== '' || n.type !== 'text')) {
		content.push({ type: 'paragraph', children: bodyNodes } as Paragraph)
	}
	content.push(...(node.children.slice(1) as Nodes[]))

	const foldable = fold === '+' || fold === '-'
	const titleEl = element(foldable ? 'summary' : 'div', { className: ['callout-title'] }, title as Nodes[])
	const contentEl = element('div', { className: ['callout-content'] }, content)
	const props: Record<string, unknown> = { className: ['callout'], dataCallout: type }
	if (foldable) {
		props.dataCalloutFold = fold
		if (fold === '+') {
			props.open = true
		}
	}
	const replacement = element(foldable ? 'details' : 'div', props, [titleEl, contentEl]) as unknown as Record<string, unknown>
	const target = node as unknown as Record<string, unknown>
	for (const key of Object.keys(target)) {
		delete target[key]
	}
	Object.assign(target, replacement)
}

const BLOCK_ID_END = /[ \t]\^([A-Za-z0-9-]+)[ \t]*$/
const BLOCK_ID_ALONE = /^\s*\^([A-Za-z0-9-]+)\s*$/

function applyBlockIds(tree: Root): void {
	visit(tree, (node, index, parent) => {
		if (node.type !== 'paragraph' || !parent || index === undefined) {
			return
		}
		const paragraph = node as Paragraph
		const last = paragraph.children[paragraph.children.length - 1]
		if (!last || last.type !== 'text') {
			return
		}
		// `^id` on its own line refers to the block before it (tables, lists).
		if (paragraph.children.length === 1) {
			const alone = last.value.match(BLOCK_ID_ALONE)
			if (alone && index > 0) {
				const previous = (parent as AnyParent).children[index - 1]
				setId(previous, alone[1])
				;(parent as AnyParent).children.splice(index, 1)
				return [SKIP, index]
			}
		}
		const match = last.value.match(BLOCK_ID_END)
		if (match) {
			last.value = last.value.slice(0, match.index)
			const target = parent.type === 'listItem' ? parent : paragraph
			setId(target as Nodes, match[1])
		}
	})
}

function setId(node: Nodes, id: string): void {
	const data = (node.data ??= {}) as { hProperties?: Record<string, unknown> }
	data.hProperties = { ...(data.hProperties ?? {}), id: `block-${id}` }
}

/** Restores `[[...]]` and `![[...]]` where the preprocessor left tokens. */
export function restoreTokens(markdown: string, tokens: WikiToken[]): string {
	return markdown.replace(TOKEN_PATTERN, (whole, index: string) => {
		const token = tokens[Number(index)]
		return token ? `${token.embed ? '!' : ''}[[${token.raw}]]` : whole
	})
}

function claimSections(tree: Root, markdown: string, tokens: WikiToken[], ctx: RenderContext): void {
	tree.children = tree.children.map((node) => {
		const start = node.position?.start
		const end = node.position?.end
		if (node.type === 'yaml' || start?.offset === undefined || end?.offset === undefined) {
			return node
		}
		const source = restoreTokens(markdown.slice(start.offset, end.offset), tokens)
		const plugin = ctx.sectionPlugins?.find((p) => p.claims(source))
		if (!plugin) {
			return node
		}
		const attrs = [
			['class', 'nw-plugin-section'],
			['data-plugin', plugin.id],
			['data-path', ctx.path],
			['data-line-start', String(start.line - 1)],
			['data-line-end', String(end.line - 1)],
			['data-source', encodeURIComponent(source)],
		].map(([k, v]) => `${k}="${escapeHtml(v)}"`).join(' ')
		return { type: 'html', value: `<div ${attrs}></div>` } as Nodes as typeof node
	})
}

function applyDirectives(tree: Root, directives: DirectiveRegistry): void {
	visit(tree, (node, index, parent) => {
		if (!parent || index === undefined) {
			return
		}
		const siblings = (parent as AnyParent).children
		if (node.type === 'code') {
			const code = node as Code
			if (!code.lang) {
				return
			}
			const handler = directives.get('code', code.lang)
			if (handler) {
				siblings[index] = { type: 'html', value: handler.render({ name: code.lang, body: code.value, attributes: {} }) }
			}
			return
		}
		if (node.type === 'containerDirective') {
			const directive = node as ContainerDirective
			let label: string | undefined
			const children = [...directive.children]
			const firstChild = children[0] as Paragraph | undefined
			if (firstChild && firstChild.type === 'paragraph' && (firstChild.data as { directiveLabel?: boolean } | undefined)?.directiveLabel) {
				label = plainText(firstChild as Nodes)
				children.shift()
			}
			const attributes = cleanAttributes(directive.attributes)
			const handler = directives.get('directive', directive.name)
			if (handler) {
				const childrenHtml = toHtml(toHast({ type: 'root', children } as Root, { allowDangerousHtml: true }), { allowDangerousHtml: true })
				siblings[index] = { type: 'html', value: handler.render({ name: directive.name, body: '', attributes, label, childrenHtml }) }
				return SKIP
			}
			siblings[index] = element('div', { className: ['nw-directive'], dataDirective: directive.name }, [
				element('div', { className: ['nw-directive-label'] }, [text(label ?? directive.name)]),
				...(children as Nodes[]),
			]) as unknown as RootContent
			return
		}
		if (node.type === 'leafDirective' || node.type === 'textDirective') {
			const directive = node as LeafDirective | TextDirective
			const attributes = cleanAttributes(directive.attributes)
			const label = directive.children.length ? plainText(directive as unknown as Nodes) : undefined
			const handler = directives.get('directive', directive.name)
			if (handler) {
				siblings[index] = { type: 'html', value: handler.render({ name: directive.name, body: '', attributes, label }) }
				return SKIP
			}
			// Not a directive anyone handles: put the original text back, so
			// ordinary prose like "Note:this" isn't swallowed.
			const marker = node.type === 'leafDirective' ? '::' : ':'
			const attrText = Object.keys(attributes).length
				? `{${Object.entries(attributes).map(([k, v]) => (v === '' ? k : `${k}="${v}"`)).join(' ')}}`
				: ''
			const restored: Nodes[] = [text(`${marker}${directive.name}`)]
			if (directive.children.length) {
				restored.push(text('['), ...(directive.children as Nodes[]), text(']'))
			}
			if (attrText) {
				restored.push(text(attrText))
			}
			if (node.type === 'leafDirective') {
				siblings[index] = { type: 'paragraph', children: restored as PhrasingContent[] } as Paragraph
			} else {
				siblings.splice(index, 1, ...restored)
				return [SKIP, index + restored.length]
			}
		}
	})
}

function cleanAttributes(attributes: Record<string, string | null | undefined> | null | undefined): Record<string, string> {
	const out: Record<string, string> = {}
	for (const [key, value] of Object.entries(attributes ?? {})) {
		out[key] = value ?? ''
	}
	return out
}

export { escapeHtml }
