/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Plugin interface for custom blocks. Obsidian plugins usually render fenced
 * code blocks with their own language name (```dataview, ```chart); other
 * tools use remark-directive containers (`:::note{kind=x}`). A handler
 * registers for either and returns HTML, which is still sanitized.
 *
 * The web UI can upgrade elements after rendering (for example Bases tables
 * or Mermaid diagrams) by looking for the classes a handler emits.
 */

export interface DirectiveInput {
	/** Code-block language or directive name. */
	name: string
	/** Body text: the code block contents, or the directive's raw markdown. */
	body: string
	/** Directive attributes (`{key=value}`); empty for code blocks. */
	attributes: Record<string, string>
	/** Directive label (`[label]`), if any. */
	label?: string
	/** HTML of the directive's children, already rendered (containers only). */
	childrenHtml?: string
}

export interface DirectiveHandler {
	/** Names this handler answers to (code-block languages or directive names). */
	names: string[]
	/** `code` for fenced blocks, `directive` for `:::name` blocks, or both. */
	kinds: Array<'code' | 'directive'>
	/** Whether output is safe to show on public pages (no live or private data). */
	publicSafe: boolean
	render(input: DirectiveInput): string
}

export class DirectiveRegistry {
	private handlers = new Map<string, DirectiveHandler>()

	constructor(handlers: DirectiveHandler[] = []) {
		for (const handler of handlers) {
			this.register(handler)
		}
	}

	register(handler: DirectiveHandler): void {
		for (const kind of handler.kinds) {
			for (const name of handler.names) {
				this.handlers.set(`${kind}:${name.toLowerCase()}`, handler)
			}
		}
	}

	get(kind: 'code' | 'directive', name: string): DirectiveHandler | undefined {
		return this.handlers.get(`${kind}:${name.toLowerCase()}`)
	}

	/** A copy without handlers that aren't safe for public pages. */
	publicOnly(): DirectiveRegistry {
		const registry = new DirectiveRegistry()
		for (const [key, handler] of this.handlers) {
			if (handler.publicSafe) {
				registry.handlers.set(key, handler)
			}
		}
		return registry
	}
}

export function escapeHtml(text: string): string {
	return text
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#39;')
}

/** Mermaid diagrams: the web UI renders `pre.mermaid` with mermaid.js. */
export const mermaidHandler: DirectiveHandler = {
	names: ['mermaid'],
	kinds: ['code'],
	publicSafe: true,
	render: ({ body }) => `<pre class="mermaid">${escapeHtml(body)}</pre>`,
}

/** Inline Bases (```base): the web UI mounts a Bases view on `div.nw-base`. */
export const baseHandler: DirectiveHandler = {
	names: ['base'],
	kinds: ['code'],
	publicSafe: true,
	render: ({ body }) => `<div class="nw-base" data-base-source="${escapeHtml(encodeURIComponent(body))}"></div>`,
}

/** Obsidian-style `:::note` style admonitions written as directives. */
export const admonitionHandler: DirectiveHandler = {
	names: ['note', 'tip', 'info', 'warning', 'danger', 'important', 'caution', 'abstract', 'todo', 'success', 'question', 'failure', 'bug', 'example', 'quote'],
	kinds: ['directive'],
	publicSafe: true,
	render: ({ name, label, attributes, childrenHtml }) => {
		const title = label || attributes.title || name.charAt(0).toUpperCase() + name.slice(1)
		return `<div class="callout" data-callout="${escapeHtml(name.toLowerCase())}"><div class="callout-title">${escapeHtml(title)}</div><div class="callout-content">${childrenHtml ?? ''}</div></div>`
	},
}

export function defaultDirectives(): DirectiveRegistry {
	return new DirectiveRegistry([mermaidHandler, baseHandler, admonitionHandler])
}
