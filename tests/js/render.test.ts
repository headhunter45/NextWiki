/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { DirectiveRegistry, defaultDirectives, renderMarkdown, type RenderContext } from '../../src/render/index.ts'

const files = [
	'Home.md',
	'Engineering/Onboarding.md',
	'Engineering/Release process.md',
	'Secret.md',
	'attachments/diagram.png',
	'attachments/report.pdf',
	'attachments/talk.mp3',
	'Projects/Projects.base',
]

const notes: Record<string, string> = {
	'Engineering/Onboarding.md': '---\ntitle: Onboarding\n---\n# Onboarding\n\nIntro text.\n\n## Laptop\n\nGet a laptop. ^laptop\n\n## Accounts\n\nAsk IT.\n',
	'Home.md': 'Home links to ![[Engineering/Onboarding]]',
}

function ctx(extra: Partial<RenderContext> = {}): RenderContext {
	return {
		path: 'Home.md',
		files,
		pageHref: (path, fragment) => `/w/1/${encodeURI(path)}${fragment ? `#${fragment}` : ''}`,
		fileUrl: (path) => `/file?path=${encodeURIComponent(path)}`,
		loadNote: async (path) => notes[path] ?? null,
		createHref: (target) => `/new?name=${encodeURIComponent(target)}`,
		...extra,
	}
}

async function html(markdown: string, extra: Partial<RenderContext> = {}): Promise<string> {
	return (await renderMarkdown(markdown, ctx(extra))).html
}

describe('wikilinks', () => {
	it('resolves to pages with labels, headings and blocks', async () => {
		const out = await html('See [[Onboarding]], [[Release process|the release]], [[Onboarding#Laptop]] and [[Onboarding#^laptop]].')
		expect(out).toContain('<a href="/w/1/Engineering/Onboarding.md" class="internal-link" data-href="Engineering/Onboarding.md">Onboarding</a>')
		expect(out).toContain('>the release</a>')
		expect(out).toContain('href="/w/1/Engineering/Onboarding.md#user-content-laptop"')
		expect(out).toContain('href="/w/1/Engineering/Onboarding.md#user-content-block-laptop"')
		expect(out).toContain('>Onboarding > Laptop</a>')
	})

	it('survives markdown emphasis characters and tables', async () => {
		const out = await html('[[my_page_name]] and *[[Home]]*\n\n| a | b |\n|---|---|\n| [[Home\\|alias]] | x |')
		expect(out).toContain('my_page_name')
		expect(out).not.toContain('<em>page</em>')
		expect(out).toContain('>alias</a>')
		expect(out).toContain('<table>')
	})

	it('marks missing pages and offers creation', async () => {
		const out = await html('[[Nowhere]]')
		expect(out).toContain('class="internal-link is-unresolved"')
		expect(out).toContain('href="/new?name=Nowhere"')
	})

	it('renders missing pages as plain text without a create link', async () => {
		const out = await html('[[Nowhere]]', { createHref: undefined })
		expect(out).toContain('<span class="internal-link is-unresolved" data-href="Nowhere">Nowhere</span>')
	})

	it('treats files the reader may not see as missing', async () => {
		const out = await html('[[Secret]] and [[report.pdf]]', { files: files.filter((f) => f !== 'Secret.md'), fileUrl: () => null, createHref: undefined })
		expect(out).not.toContain('/w/1/Secret.md')
		expect(out).not.toContain('/file?')
		expect(out).toContain('is-unresolved')
	})

	it('leaves code alone', async () => {
		const out = await html('`[[Home]]`\n\n```\n[[Home]]\n```')
		expect(out).not.toContain('internal-link')
		expect(out).toContain('[[Home]]')
	})
})

describe('embeds', () => {
	it('embeds images with sizes, audio, pdf links and bases', async () => {
		const out = await html('![[diagram.png|300]]\n\n![[talk.mp3]]\n\n![[report.pdf]]\n\n![[Projects.base#Active]]')
		expect(out).toContain('<img src="/file?path=attachments%2Fdiagram.png" alt="diagram.png" width="300">')
		expect(out).toContain('<audio controls src="/file?path=attachments%2Ftalk.mp3"></audio>')
		expect(out).toContain('nw-file-embed')
		expect(out).toContain('<div class="nw-base" data-base-path="Projects/Projects.base" data-base-view="Active"></div>')
	})

	it('transcludes notes, sections and blocks', async () => {
		const whole = await html('![[Onboarding]]')
		expect(whole).toContain('<div class="nw-embed" data-embed-path="Engineering/Onboarding.md">')
		expect(whole).toContain('Intro text.')
		expect(whole).not.toContain('title: Onboarding')
		expect(whole).not.toMatch(/<p>\s*<div/)

		const sectionOut = await html('![[Onboarding#Laptop]]')
		expect(sectionOut).toContain('Get a laptop.')
		expect(sectionOut).not.toContain('Ask IT.')

		const block = await html('![[Onboarding#^laptop]]')
		expect(block).toContain('Get a laptop.')
		expect(block).not.toContain('Intro text.')
	})

	it('stops recursive transclusion', async () => {
		const out = await html('![[Home]]', { path: 'Engineering/Onboarding.md', loadNote: async () => '![[Home]]' })
		expect(out.match(/nw-embed/g)?.length).toBeLessThanOrEqual(4)
	})
})

describe('obsidian syntax', () => {
	it('renders callouts, including foldable ones and custom titles', async () => {
		const out = await html('> [!warning] Be careful\n> Body **text**\n\n> [!tip]- Hidden\n> Inside\n\n> [!note]\n> Plain')
		expect(out).toContain('<div class="callout" data-callout="warning"><div class="callout-title">Be careful</div><div class="callout-content"><p>Body <strong>text</strong></p></div></div>')
		expect(out).toContain('<details class="callout" data-callout="tip" data-callout-fold="-"><summary class="callout-title">Hidden</summary>')
		expect(out).toContain('<div class="callout-title">Note</div>')
	})

	it('keeps plain blockquotes', async () => {
		expect(await html('> just a quote')).toContain('<blockquote>')
	})

	it('strips comments everywhere', async () => {
		const out = await html('Visible %%hidden%% text\n\n%%\nsecret block\n%%\nAfter')
		expect(out).toContain('Visible  text')
		expect(out).not.toContain('hidden')
		expect(out).not.toContain('secret')
		expect(out).toContain('After')
	})

	it('renders highlights, tags and block ids', async () => {
		const out = await html('Some ==marked== text #project/alpha and #123\n\nA block ^my-id', { tagHref: (t) => `/tags/${t}` })
		expect(out).toContain('<mark>marked</mark>')
		expect(out).toContain('<a href="/tags/project/alpha" class="tag" data-tag="project/alpha">#project/alpha</a>')
		expect(out).not.toContain('data-tag="123"')
		expect(out).toContain('<p id="user-content-block-my-id">A block</p>')
	})

	it('resolves relative markdown links and images', async () => {
		const out = await html('[Docs](Engineering/Release%20process.md#Steps) ![pic](attachments/diagram.png) [web](https://example.com)')
		expect(out).toContain('href="/w/1/Engineering/Release%20process.md#user-content-steps"')
		expect(out).toContain('src="/file?path=attachments%2Fdiagram.png"')
		expect(out).toContain('href="https://example.com"')
	})

	it('returns frontmatter and headings', async () => {
		const result = await renderMarkdown('---\ntitle: Hi\ntags: [a, b]\n---\n# One\n## Two', ctx())
		expect(result.frontmatter).toEqual({ title: 'Hi', tags: ['a', 'b'] })
		expect(result.headings).toEqual([
			{ depth: 1, text: 'One', id: 'user-content-one' },
			{ depth: 2, text: 'Two', id: 'user-content-two' },
		])
		expect(result.html).not.toContain('title: Hi')
	})

	it('renders math with KaTeX', async () => {
		expect(await html('Inline $x^2$ math')).toContain('katex')
	})
})

describe('directives and code blocks', () => {
	it('uses built-in handlers for mermaid and base blocks', async () => {
		const out = await html('```mermaid\ngraph TD; A-->B\n```\n\n```base\nviews:\n  - type: table\n```')
		expect(out).toContain('<pre class="mermaid">graph TD; A-->B</pre>')
		expect(out).toContain('class="nw-base" data-base-source="views%3A%0A%20%20-%20type%3A%20table"')
	})

	it('renders registered and unknown container directives', async () => {
		const out = await html(':::warning[Heads up]\nCareful **now**\n:::\n\n:::custom{kind=x}\nInner\n:::')
		expect(out).toContain('<div class="callout" data-callout="warning"><div class="callout-title">Heads up</div>')
		expect(out).toContain('<strong>now</strong>')
		expect(out).toContain('<div class="nw-directive" data-directive="custom"><div class="nw-directive-label">custom</div><p>Inner</p></div>')
	})

	it('keeps prose that only looks like a text directive', async () => {
		const out = await html('Note:this stays and so does a ratio of 3:2.')
		expect(out).toContain('Note:this stays')
	})

	it('supports custom handlers and drops unsafe ones for public pages', async () => {
		const registry = defaultDirectives()
		registry.register({ names: ['secretstats'], kinds: ['code'], publicSafe: false, render: () => '<div class="stats">42</div>' })
		const out = await html('```secretstats\nx\n```', { directives: registry })
		expect(out).toContain('<div class="stats">42</div>')
		const publicOut = await html('```secretstats\nx\n```', { directives: registry.publicOnly() })
		expect(publicOut).not.toContain('42</div>')
		expect(registry.publicOnly()).toBeInstanceOf(DirectiveRegistry)
	})
})

describe('sanitizing', () => {
	it('removes scripts, handlers and javascript links', async () => {
		const out = await html('<script>alert(1)</script><img src="x" onerror="alert(1)"><a href="javascript:alert(1)">x</a><iframe src="https://evil"></iframe>')
		expect(out).not.toContain('<script')
		expect(out).not.toContain('onerror')
		expect(out).not.toContain('javascript:')
		expect(out).not.toContain('<iframe')
	})

	it('prefixes ids from raw HTML', async () => {
		expect(await html('<div id="app">x</div>')).toContain('id="user-content-app"')
	})

	it('does not let directive handlers inject scripts', async () => {
		const registry = new DirectiveRegistry([{ names: ['bad'], kinds: ['code'], publicSafe: true, render: () => '<script>alert(1)</script><b>ok</b>' }])
		const out = await html('```bad\n```', { directives: registry })
		expect(out).not.toContain('<script')
		expect(out).toContain('<b>ok</b>')
	})
})
