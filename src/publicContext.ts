/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { defaultDirectives, type DirectiveRegistry, type RenderContext } from './render/index.ts'

export interface PublicPageSummary {
	path: string
	/** Where visitors find it: its permalink, or its path. */
	address?: string
	title: string
	frontmatter: string | null
	publishedAt: number | null
}

export interface PublicSite {
	/** Base URL of the public site, e.g. `/apps/nextwiki/s/docs/`. */
	base: string
	/** API base, e.g. `/apps/nextwiki/api/public/docs`. */
	api: string
	/** Public pages and the attachments in their manifests. */
	files: string[]
	loadPublished: (path: string) => Promise<string | null>
	directives?: DirectiveRegistry
	/** A page's public address (its permalink), when it differs from its path. */
	addressOf?: (path: string) => string | undefined
}

export function encodePath(path: string): string {
	return path.split('/').map(encodeURIComponent).join('/')
}

/**
 * Render context for anonymous visitors. Only public pages and their
 * published attachments are in `files`, so links and embeds to anything else
 * render as plain text; there are no "create page" links; and directive
 * handlers that aren't marked safe for public pages are dropped.
 */
export function publicContext(site: PublicSite, path: string): RenderContext {
	const visible = new Set(site.files)
	return {
		path,
		files: site.files,
		pageHref: (target, fragment) => `${site.base}${encodePath(site.addressOf?.(target) ?? target)}${fragment ? `#${fragment}` : ''}`,
		fileUrl: (target) => (visible.has(target) ? `${site.api}/file?path=${encodeURIComponent(target)}` : null),
		loadNote: async (target) => (visible.has(target) ? site.loadPublished(target) : null),
		directives: (site.directives ?? defaultDirectives()).publicOnly(),
	}
}
