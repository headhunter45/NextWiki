/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ref, watch, type Ref } from 'vue'

function storedFlag(key: string, fallback: boolean): Ref<boolean> {
	let initial = fallback
	try {
		const saved = window.localStorage.getItem(key)
		if (saved !== null) {
			initial = saved === '1'
		}
	} catch {
		// Storage can be blocked; the default is fine then.
	}
	const flag = ref(initial)
	watch(flag, (value) => {
		try {
			window.localStorage.setItem(key, value ? '1' : '0')
		} catch {
			// Not remembered across reloads, but still works for this page.
		}
	})
	return flag
}

/** Whether a page's properties (frontmatter) are expanded, in the side column and the editor. */
export const propertiesOpen = storedFlag('nextwiki:properties-open', true)
