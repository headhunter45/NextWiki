/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import type { PageInfo, SidePanel } from '../../src/plugins.ts'
import { pagePanels, settleSidebar, sidebarOpen, sidebarTab, tabPanels } from '../../src/sidebar.ts'

const page = (frontmatter: Record<string, unknown>): PageInfo => ({ wikiId: 1, path: 'A.md', frontmatter, mode: 'working', canWrite: true })
const panel = (id: string, extra: Partial<SidePanel> = {}): SidePanel => ({ id, title: id, mount: () => undefined, ...extra })
const state = panel('state', {
	autoOpen: (p) => typeof p.frontmatter.state === 'object' && p.frontmatter.state !== null,
})

describe('settleSidebar', () => {
	it('opens on the asking panel\'s tab when a panel asks', () => {
		sidebarOpen.value = false
		settleSidebar('1:with-state', [panel('other'), state], page({ state: { n: 1 } }))
		expect(sidebarOpen.value).toBe(true)
		expect(sidebarTab.value).toBe('nw-plugin-state')
	})

	it('stays closed when no panel asks', () => {
		sidebarOpen.value = true
		settleSidebar('1:plain', [state], page({ title: 'x' }))
		expect(sidebarOpen.value).toBe(false)
	})

	it('leaves the user\'s choice alone on the same page', () => {
		settleSidebar('1:same', [state], page({}))
		sidebarOpen.value = true
		settleSidebar('1:same', [state], page({}))
		expect(sidebarOpen.value).toBe(true)
	})

	it('ignores a panel whose check throws', () => {
		settleSidebar('1:throws', [panel('bad', { autoOpen: () => { throw new Error('x') } })], page({}))
		expect(sidebarOpen.value).toBe(false)
	})
})

describe('tabs and sections', () => {
	it('puts panels in tabs by default, sorted by order then title', () => {
		const list = [panel('b'), panel('a'), panel('first', { order: 1 }), panel('inline', { placement: 'page' })]
		expect(tabPanels(list).map((p) => p.id)).toEqual(['first', 'a', 'b'])
		expect(pagePanels(list).map((p) => p.id)).toEqual(['inline'])
	})
})
