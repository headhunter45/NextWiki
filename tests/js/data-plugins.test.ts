/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { evaluateBase, parseBase } from '../../src/render/bases/engine.ts'
import { csvRows, parseDataFile, parseSource, propertiesByFile, recordColumns, recordsToRows } from '../../src/render/bases/data.ts'
import { renderMarkdown, type RenderContext, type SectionPlugin } from '../../src/render/index.ts'

describe('data files', () => {
	it('parses CSV with quotes, newlines and types', () => {
		expect(csvRows('a,b\n"x, y","say ""hi""\nthere"\n')).toEqual([['a', 'b'], ['x, y', 'say "hi"\nthere']])
		const records = parseDataFile('d.csv', 'name,count,ok,zip\nSword,3,true,02134\nShield,,false,\n')
		expect(records).toEqual([
			{ name: 'Sword', count: 3, ok: true, zip: '02134' },
			{ name: 'Shield', count: null, ok: false, zip: null },
		])
		expect(parseDataFile('d.csv', 'a;b\n1;2\n')).toEqual([{ a: 1, b: 2 }])
	})

	it('reads JSON arrays and nested lists', () => {
		expect(parseDataFile('g.json', '[{"a":1},{"a":2}]')).toHaveLength(2)
		expect(parseDataFile('g.json', '{"items":{"weapons":[{"n":"Axe"}]}}', 'items.weapons')).toEqual([{ n: 'Axe' }])
		expect(() => parseDataFile('g.json', '{"a":1}')).toThrow(/not a list/)
	})

	it('parses source keys', () => {
		expect(parseSource('data/game.json#items')).toEqual({ file: 'data/game.json', pointer: 'items' })
		expect(parseSource('notes.md')).toBeNull()
	})

	it('runs a base over a data file', () => {
		const records = parseDataFile('assets.csv', 'name,kind,size\nTree,model,12\nWind,audio,3\nRock,model,5\n')
		const spec = parseBase('source: assets.csv\nfilters: kind == "model"\nviews:\n  - type: table\n    sort:\n      - property: size\n')
		const result = evaluateBase(spec, recordsToRows('assets.csv', records), { defaultOrder: recordColumns(records) })
		expect(result.columns.map((c) => c.label)).toEqual(['name', 'kind', 'size'])
		expect(result.groups[0].rows.map((r) => r.cells['note.name'].text)).toEqual(['Rock', 'Tree'])
	})

	it('maps property files to files', () => {
		const map = propertiesByFile([{ file: 'models/tree.glb', polys: 1200 }, { path: '/audio/wind.ogg', loop: true }, { name: 'no file' }])
		expect(map.get('models/tree.glb')).toEqual({ polys: 1200 })
		expect(map.get('audio/wind.ogg')).toEqual({ loop: true })
		expect(map.size).toBe(2)
	})

	it('supports the cards view type', () => {
		const result = evaluateBase(parseBase('views:\n  - type: cards\n    image: cover\n'), [])
		expect(result.supportedType).toBe(true)
		expect(result.view.image).toBe('cover')
	})
})

describe('plugin sections', () => {
	const plugin: SectionPlugin = { id: 'planb', claims: (md) => /(^|[^a-zA-Z0-9/]):{1,}[a-zA-Z][\w-]*/.test(md) }
	const ctx: RenderContext = {
		path: 'Scenes/Lobby.md',
		files: ['Scenes/Lobby.md', 'People/Karina.md'],
		pageHref: (p) => `/w/${p}`,
		fileUrl: () => null,
		sectionPlugins: [plugin],
	}

	it('leaves claimed blocks to the plugin with their source and lines', async () => {
		const md = '---\nstate: {}\n---\n# Lobby\n\nPlain text with [[Karina]].\n\n:::if{f_met}\nYou know [[People/Karina]].\n:::\n\n:note[A] here\n'
		const { html } = await renderMarkdown(md, ctx)
		expect(html).toContain('<h1')
		expect(html).toContain('Plain text with')
		const sections = [...html.matchAll(/<div class="nw-plugin-section" data-plugin="planb" data-path="Scenes\/Lobby.md" data-line-start="(\d+)" data-line-end="(\d+)" data-source="([^"]*)"><\/div>/g)]
		expect(sections).toHaveLength(2)
		expect(sections[0][1]).toBe('7')
		expect(sections[0][2]).toBe('9')
		expect(decodeURIComponent(sections[0][3])).toBe(':::if{f_met}\nYou know [[People/Karina]].\n:::')
		expect(decodeURIComponent(sections[1][3])).toBe(':note[A] here')
		// The built-in admonition handler doesn't get claimed blocks.
		expect(html).not.toContain('data-callout="note"')
	})

	it('renders normally without plugins', async () => {
		const { html } = await renderMarkdown(':::note\nHi\n:::\n', { ...ctx, sectionPlugins: [] })
		expect(html).toContain('data-callout="note"')
	})
})
