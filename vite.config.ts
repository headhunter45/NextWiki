/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { execFileSync } from 'node:child_process'
import { createAppConfig } from '@nextcloud/vite-config'

/** The commit and time of this build, shown in the app so you can tell which build is deployed. */
function buildStamp(): string {
	let commit = 'unknown'
	try {
		commit = execFileSync('git', ['rev-parse', '--short', 'HEAD'], { encoding: 'utf8' }).trim()
	} catch {
		// Not a git checkout.
	}
	return `${commit} built ${new Date().toISOString().slice(0, 16).replace('T', ' ')} UTC`
}

export default createAppConfig({
	main: 'src/main.ts',
	public: 'src/public.ts',
}, {
	inlineCSS: false,
	extractLicenseInformation: false,
	createEmptyCSSEntryPoints: true,
	config: {
		define: {
			__NEXTWIKI_BUILD__: JSON.stringify(buildStamp()),
		},
	},
})
