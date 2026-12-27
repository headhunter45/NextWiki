/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { publicContext, type PublicSite } from '../../src/publicContext.ts'
import { DirectiveRegistry, renderMarkdown } from '../../src/render/index.ts'

// Only Guide.md and FAQ.md are public; Guide's manifest has img/a.png.
const published: Record<string, string> = {
	'Guide.md': '# Guide\n\nSee [[FAQ]].',
	'FAQ.md': '# FAQ\n\nAnswers.',
}

function site(directives?: DirectiveRegistry): PublicSite {
	return {
		base: '/s/docs/',
		api: '/api/public/docs',
		files: ['FAQ.md', 'Guide.md', 'img/a.png'],
		loadPublished: async (path) => published[path] ?? null,
		directives,
	}
}

async function render(markdown: string, directives?: DirectiveRegistry): Promise<string> {
	return (await renderMarkdown(markdown, publicContext(site(directives), 'Guide.md'))).html
}

describe('public pages do not leak', () => {
	it('links to public pages', async () => {
		expect(await render('[[FAQ]]')).toContain('href="/s/docs/FAQ.md"')
	})

	it('renders links to private pages as plain text without a create link', async () => {
		const out = await render('[[Salaries 2027]] and [secret](Secret.md)')
		expect(out).not.toContain('href="/s/docs/Salaries')
		expect(out).not.toContain('Secret.md"')
		expect(out).toContain('<span class="internal-link is-unresolved"')
		expect(out).not.toContain('create')
	})

	it('does not transclude private pages', async () => {
		const out = await render('![[Secret]]')
		expect(out).toContain('nw-embed is-unresolved')
		expect(out).not.toContain('data-embed-path')
	})

	it('transcludes public pages from their published revision', async () => {
		expect(await render('![[FAQ]]')).toContain('Answers.')
	})

	it('serves only manifest attachments', async () => {
		const out = await render('![[a.png]] ![[private.png]] ![](img/other.jpg)')
		expect(out).toContain('src="/api/public/docs/file?path=img%2Fa.png"')
		expect(out).not.toContain('private.png"')
		expect(out).not.toContain('other.jpg"')
	})

	it('drops directive handlers that are not marked public-safe', async () => {
		const registry = new DirectiveRegistry([{ names: ['internal'], kinds: ['code'], publicSafe: false, render: () => '<b>private data</b>' }])
		expect(await render('```internal\nx\n```', registry)).not.toContain('private data')
	})

	it('strips comments from published content', async () => {
		expect(await render('Visible %%internal note%%')).not.toContain('internal note')
	})
})
