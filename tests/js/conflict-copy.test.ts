/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { hasConflictMarkers, threeWayMerge } from '../../src/merge.ts'

describe('merging a conflicted copy', () => {
	it('labels the two sides and finds leftover markers', () => {
		const outcome = threeWayMerge('a\nb\nc', 'a\nmine\nc', 'a\ntheirs\nc', { yours: 'this page', theirs: 'conflicted copy' })
		expect(outcome.conflicts).toBe(1)
		expect(outcome.text).toContain('<<<<<<< this page')
		expect(outcome.text).toContain('>>>>>>> conflicted copy')
		expect(hasConflictMarkers(outcome.text)).toBe(true)
		expect(hasConflictMarkers('a\nmine\nc')).toBe(false)
	})

	it('takes changes from both sides where they do not overlap', () => {
		const outcome = threeWayMerge('one\ntwo\nthree', 'ONE\ntwo\nthree', 'one\ntwo\nTHREE', { yours: 'this page', theirs: 'conflicted copy' })
		expect(outcome).toEqual({ text: 'ONE\ntwo\nTHREE', conflicts: 0 })
	})
})
