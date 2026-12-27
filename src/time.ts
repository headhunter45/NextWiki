/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getLanguage } from '@nextcloud/l10n'

/** "3 days ago" for a Unix timestamp in seconds. */
export function relative(seconds: number): string {
	const diff = seconds * 1000 - Date.now()
	const format = new Intl.RelativeTimeFormat(getLanguage(), { numeric: 'auto' })
	const units: Array<[Intl.RelativeTimeFormatUnit, number]> = [['year', 31_536_000_000], ['month', 2_592_000_000], ['week', 604_800_000], ['day', 86_400_000], ['hour', 3_600_000], ['minute', 60_000]]
	for (const [unit, ms] of units) {
		if (Math.abs(diff) >= ms) {
			return format.format(Math.round(diff / ms), unit)
		}
	}
	return format.format(0, 'minute')
}

/** Date and time for a Unix timestamp in seconds. */
export function absolute(seconds: number): string {
	return new Date(seconds * 1000).toLocaleString(getLanguage(), { dateStyle: 'medium', timeStyle: 'short' })
}
