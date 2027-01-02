/**
 * @vitest-environment happy-dom
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showInfo: vi.fn(), showSuccess: vi.fn() }))
vi.mock('../../src/api.ts', () => ({ api: { content: vi.fn(async () => '# Page'), fileText: vi.fn(async () => '{}'), fileUrl: (id: number, path: string) => `/file/${id}/${path}` } }))
vi.mock('../../src/store.ts', () => ({
	state: { current: { wiki: { id: 1 }, files: ['Home.md', 'data.json'], pages: [{ path: 'Home.md', frontmatter: 'title: Home' }] } },
}))

const { installObsidianHost } = await import('../../src/obsidian/host.ts')
const registry = await import('../../src/obsidian/registry.ts')

installObsidianHost()
const obsidian = window.NextWikiObsidian!.require('obsidian') as typeof import('../../src/obsidian/api.ts')

class Counter extends obsidian.MarkdownRenderChild {
	onload() {
		this.containerEl.createDiv({ cls: 'counted', text: 'child loaded' })
	}
}

class ExamplePlugin extends obsidian.Plugin {
	settings = { label: 'Items' }
	async onload() {
		this.registerMarkdownCodeBlockProcessor('items', (source, el, ctx) => {
			const list = el.createEl('ul', { cls: 'items' })
			for (const line of source.split('\n')) {
				list.createEl('li', { text: line })
			}
			el.createSpan({ text: this.settings.label })
			ctx.addChild(new Counter(el))
		})
		this.addSettingTab(new ExampleTab(this.app, this))
	}
}

class ExampleTab extends obsidian.PluginSettingTab {
	constructor(app: InstanceType<typeof obsidian.App>, private owner: ExamplePlugin) {
		super(app, owner)
	}

	display() {
		new obsidian.Setting(this.containerEl)
			.setName('Label')
			.addText((text) => text.setValue(this.owner.settings.label).onChange((value) => { this.owner.settings.label = value }))
	}
}

describe('Obsidian compatibility layer', () => {
	it('adds Obsidian DOM helpers', () => {
		const el = document.createElement('div')
		const child = el.createDiv({ cls: 'a b', text: 'hi', attr: { 'data-x': '1' } })
		expect(child.outerHTML).toBe('<div class="a b" data-x="1">hi</div>')
		child.toggleClass('b', false)
		child.addClass('c')
		expect(child.className).toBe('a c')
		el.empty()
		expect(el.childNodes.length).toBe(0)
	})

	it('runs a plugin code block processor and its children', () => {
		window.NextWikiObsidian!.start({ id: 'example', name: 'Example', version: '1.0.0' }, { default: ExamplePlugin })
		const root = document.createElement('div')
		root.innerHTML = '<p>Before</p><pre><code class="language-items">one\ntwo\n</code></pre><pre><code class="language-js">x</code></pre>'
		const cleanup = registry.runObsidianProcessors(root, 'Home.md', {})
		expect(root.querySelectorAll('.items li').length).toBe(2)
		expect(root.querySelector('.block-language-items')?.textContent).toContain('Items')
		expect(root.querySelector('.counted')).not.toBeNull()
		expect(root.querySelector('code.language-js')).not.toBeNull()
		cleanup()
	})

	it('draws the plugin settings tab and keeps changes', () => {
		const tab = registry.settingTabs.find((t) => t.pluginId === 'example')!
		const host = document.createElement('div')
		tab.show(host)
		const input = host.querySelector('input')!
		expect(host.querySelector('.setting-item-name')?.textContent).toBe('Label')
		input.value = 'Things'
		input.dispatchEvent(new Event('input'))
		const root = document.createElement('div')
		root.innerHTML = '<pre><code class="language-items">a</code></pre>'
		registry.runObsidianProcessors(root, 'Home.md', {})
		expect(root.textContent).toContain('Things')
	})

	it('reads the wiki but refuses writes', async () => {
		const app = new obsidian.App({ files: () => ['Home.md'], read: async () => 'text', frontmatter: () => ({ title: 'Home' }), activePath: () => 'Home.md' }, (p) => p)
		expect(app.vault.getMarkdownFiles().map((f) => f.basename)).toEqual(['Home'])
		expect(await app.vault.read(app.vault.getFiles()[0])).toBe('text')
		expect(app.metadataCache.getFileCache(app.vault.getFiles()[0])?.frontmatter).toEqual({ title: 'Home' })
		await expect(app.vault.modify()).rejects.toThrow()
	})

	it('answers only modules it can give', () => {
		expect(() => window.NextWikiObsidian!.require('fs')).toThrow(/can't give/)
		expect(window.NextWikiObsidian!.require('@codemirror/state')).toBeTruthy()
	})
})
