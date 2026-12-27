/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { DirectiveRegistry } from './directives.ts'

/**
 * What the renderer needs to know about the wiki around the page. The web UI,
 * public pages and static export each supply their own, which is how the same
 * renderer can show drafts to editors and only published pages to visitors.
 */
export interface RenderContext {
	/** Wiki-relative path of the page being rendered. */
	path: string
	/**
	 * Every file the reader may see, wiki-relative. For public pages this is
	 * only published pages and the attachments in their manifests, so links to
	 * anything else render as plain text.
	 */
	files: string[]
	/** URL of a page (and optional element id) in this view. */
	pageHref(path: string, fragment?: string): string
	/** URL of an attachment, or null when the reader may not see it. */
	fileUrl(path: string): string | null
	/** Markdown of a page to transclude (`![[Page]]`), or null when unavailable. */
	loadNote?(path: string): Promise<string | null>
	/** URL to create a missing page; when absent, missing links render as text. */
	createHref?(target: string): string
	/** URL for a tag; when absent, tags render as plain labels. */
	tagHref?(tag: string): string
	/** Code-block and `:::directive` handlers. Defaults to the built-ins. */
	directives?: DirectiveRegistry
	/** Depth limit for nested transclusion (default 3). */
	maxEmbedDepth?: number
}

export interface Heading {
	depth: number
	text: string
	id: string
}

export interface RenderResult {
	html: string
	/** Parsed properties (empty when there is no frontmatter or it is invalid). */
	frontmatter: Record<string, unknown>
	frontmatterError?: string
	headings: Heading[]
}
