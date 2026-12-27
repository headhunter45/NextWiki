/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { api, pageUrl } from './api.ts'
import { sectionClaims } from './plugins.ts'
import { defaultDirectives, type RenderContext } from './render/index.ts'
import { state } from './store.ts'

/**
 * Render context for signed-in editors and readers: every file in the wiki
 * is visible, missing pages get a "create" link, and embeds load either the
 * working copy or the published revision.
 */
export function appContext(wikiId: number, path: string, version: 'working' | 'published'): RenderContext {
	return {
		path,
		files: state.current?.files ?? [],
		pageHref: (target, fragment) => pageUrl(wikiId, target, fragment),
		// Published pages show attachments as they were when published.
		fileUrl: (target) => (version === 'published' ? api.publishedFileUrl(wikiId, path, target) : api.fileUrl(wikiId, target)),
		loadNote: async (target) => {
			try {
				return await api.content(wikiId, target, version)
			} catch {
				if (version === 'published') {
					// Not published yet: show the working copy to signed-in users.
					try {
						return await api.content(wikiId, target, 'working')
					} catch {
						return null
					}
				}
				return null
			}
		},
		createHref: (target) => `${pageUrl(wikiId, /\.md$/i.test(target) ? target : `${target}.md`)}?create=1`,
		directives: defaultDirectives(),
		sectionPlugins: sectionClaims(version),
	}
}
