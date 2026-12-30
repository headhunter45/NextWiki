/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The right-hand sidebar. NextWiki owns it and draws it beside the content,
 * like the navigation on the left. The view on screen (a page or the editor)
 * says what it shows; plugins add tabs or sections through their side panels.
 */

import { ref, shallowRef } from 'vue'
import type { PageInfo, PluginHelpers, SidePanel } from './plugins.ts'
import type { Heading } from './render/index.ts'

export interface SidebarView {
	title: string
	subtitle?: string
	page: PageInfo
	helpers: PluginHelpers
	panels: SidePanel[]
	/** Built-in sections of the Page tab; left out in the editor. */
	properties?: Record<string, unknown>
	headings?: Heading[]
	links?: Array<{ id: number, path: string, title: string }>
}

/** What the sidebar shows, or null where there is no page (the sidebar is then hidden). */
export const sidebarView = shallowRef<SidebarView | null>(null)

/** Whether the sidebar is open. It starts closed. */
export const sidebarOpen = ref(false)

/** The tab on show: `nw-page`, or `nw-plugin-<panel id>`. */
export const sidebarTab = ref('nw-page')

let settledFor: string | null = null

/**
 * Opens or closes the sidebar for a page that has just appeared: open when
 * one of its panels asks to (for example a state inspector on a page with
 * state), closed otherwise. Called again for the same page, as on every
 * render or when switching to the editor, it leaves the user's choice alone.
 */
export function settleSidebar(key: string, panels: SidePanel[], page: PageInfo): void {
	if (settledFor === key) {
		return
	}
	settledFor = key
	const asking = panels.find((panel) => {
		try {
			return panel.autoOpen?.(page) === true
		} catch {
			return false
		}
	})
	sidebarOpen.value = asking !== undefined
	if (asking) {
		sidebarTab.value = (asking.placement ?? 'tab') === 'tab' ? `nw-plugin-${asking.id}` : 'nw-page'
	}
}

/** Panels drawn as their own tabs, in tab order. */
export function tabPanels(panels: SidePanel[]): SidePanel[] {
	return panels
		.filter((panel) => (panel.placement ?? 'tab') === 'tab')
		.sort((a, b) => (a.order ?? 10) - (b.order ?? 10) || a.title.localeCompare(b.title))
}

/** Panels drawn as sections at the top of the Page tab. */
export function pagePanels(panels: SidePanel[]): SidePanel[] {
	return panels.filter((panel) => panel.placement === 'page')
}
