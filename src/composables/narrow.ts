/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { onBeforeUnmount, ref } from 'vue'

/** Phone-width screens, where the editor stacks and shows the format bar. */
export const NARROW_QUERY = '(max-width: 700px)'

export function useNarrow() {
	const query = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia(NARROW_QUERY) : null
	const narrow = ref(query?.matches ?? false)
	const update = (event: MediaQueryListEvent) => { narrow.value = event.matches }
	query?.addEventListener('change', update)
	onBeforeUnmount(() => query?.removeEventListener('change', update))
	return narrow
}
