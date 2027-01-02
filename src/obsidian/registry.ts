/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * What Obsidian plugins registered, kept apart from the compatibility layer
 * itself so the wiki can look here without loading that layer. The layer
 * (host.ts) is only loaded when an Obsidian plugin is installed.
 */

export interface ProcessorContext {
	sourcePath: string
	frontmatter: Record<string, unknown>
	/** Ties a child's life to the rendered block. */
	addChild(child: { load(): void, unload(): void }): void
	getSectionInfo(el: HTMLElement): null
}

export type CodeBlockProcessor = (source: string, el: HTMLElement, ctx: ProcessorContext) => void | Promise<unknown>
export type PostProcessor = (el: HTMLElement, ctx: ProcessorContext) => void | Promise<unknown>

export interface SettingTabEntry {
	pluginId: string
	name: string
	/** Draws the tab into a container; returns a function that tears it down. */
	show(container: HTMLElement): () => void
}

export const codeBlockProcessors = new Map<string, { pluginId: string, handler: CodeBlockProcessor }>()
export const postProcessors: Array<{ pluginId: string, handler: PostProcessor }> = []
export const settingTabs: SettingTabEntry[] = []

/**
 * Runs the Obsidian plugins' code block and post processors on rendered
 * markdown. Returns a cleanup for the children they added.
 */
export function runObsidianProcessors(root: HTMLElement, sourcePath: string, frontmatter: Record<string, unknown>): () => void {
	if (!codeBlockProcessors.size && !postProcessors.length) {
		return () => undefined
	}
	const children: Array<{ unload(): void }> = []
	const ctx: ProcessorContext = {
		sourcePath,
		frontmatter,
		addChild(child) {
			children.push(child)
			try {
				child.load()
			} catch (e) {
				console.warn('NextWiki: an Obsidian plugin failed to start part of the page', e)
			}
		},
		getSectionInfo: () => null,
	}
	for (const code of Array.from(root.querySelectorAll<HTMLElement>('pre > code[class*="language-"]'))) {
		const lang = [...code.classList].find((c) => c.startsWith('language-'))?.slice('language-'.length) ?? ''
		const entry = codeBlockProcessors.get(lang.toLowerCase())
		const pre = code.parentElement
		if (!entry || !pre) {
			continue
		}
		const el = document.createElement('div')
		el.className = `block-language-${lang} nw-obsidian-block`
		pre.replaceWith(el)
		const source = (code.textContent ?? '').replace(/\n$/, '')
		guard(entry.pluginId, () => entry.handler(source, el, ctx))
	}
	for (const { pluginId, handler } of postProcessors) {
		guard(pluginId, () => handler(root, ctx))
	}
	return () => {
		for (const child of children.splice(0)) {
			try {
				child.unload()
			} catch {
				// A plugin's cleanup failing shouldn't stop the others.
			}
		}
	}
}

function guard(pluginId: string, run: () => void | Promise<unknown>): void {
	try {
		const result = run()
		if (result && typeof (result as Promise<unknown>).catch === 'function') {
			(result as Promise<unknown>).catch((e) => console.warn(`NextWiki: the Obsidian plugin ${pluginId} failed`, e))
		}
	} catch (e) {
		console.warn(`NextWiki: the Obsidian plugin ${pluginId} failed`, e)
	}
}
