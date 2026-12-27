/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { merge } from 'node-diff3'

export interface MergeOutcome {
	text: string
	conflicts: number
}

/**
 * Three-way line merge of the editor's text ("yours") with a version saved
 * elsewhere meanwhile ("theirs"), from the version both started from. Lines
 * both sides changed differently are wrapped in git-style conflict markers.
 */
export function threeWayMerge(base: string, yours: string, theirs: string): MergeOutcome {
	if (yours === theirs) {
		return { text: yours, conflicts: 0 }
	}
	if (yours === base) {
		return { text: theirs, conflicts: 0 }
	}
	if (theirs === base) {
		return { text: yours, conflicts: 0 }
	}
	const result = merge(yours.split('\n'), base.split('\n'), theirs.split('\n'), {
		label: { a: 'your version', b: 'saved version' },
	})
	const lines = result.result.map(String)
	return {
		text: lines.join('\n'),
		conflicts: lines.filter((line) => line.startsWith('<<<<<<<')).length,
	}
}
