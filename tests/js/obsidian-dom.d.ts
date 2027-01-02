/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Types for the DOM helpers the Obsidian layer installs, for its tests only:
// the app itself never relies on them.
import type { DomElementInfo } from '../../src/obsidian/dom.ts'

declare global {
	interface Node {
		createEl<K extends keyof HTMLElementTagNameMap>(tag: K, info?: DomElementInfo | string): HTMLElementTagNameMap[K]
		createDiv(info?: DomElementInfo | string): HTMLDivElement
		createSpan(info?: DomElementInfo | string): HTMLSpanElement
		empty(): void
	}
	interface Element {
		toggleClass(classes: string | string[], value: boolean): void
		addClass(...classes: string[]): void
	}
}
