/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { outFile, pageLink, relativeUrl } from '../../src/exportPaths.ts'

describe('export paths', () => {
	it('puts pages in folders with the home page at the top', () => {
		expect(outFile('Home.md', 'Home.md')).toBe('index.html')
		expect(outFile('Engineering/Onboarding.md', 'Home.md')).toBe('Engineering/Onboarding/index.html')
	})

	it('builds relative links that work on any web server', () => {
		const from = 'Engineering/Onboarding/index.html'
		expect(pageLink(from, 'Home.md', 'Home.md')).toBe('../../')
		expect(pageLink(from, 'Engineering/Release process.md', 'Home.md', 'steps')).toBe('../Release%20process/#steps')
		expect(pageLink('index.html', 'Engineering/Onboarding.md', 'Home.md')).toBe('./Engineering/Onboarding/')
		expect(pageLink(from, 'Engineering/Onboarding.md', 'Home.md')).toBe('./')
		expect(relativeUrl(from, 'attachments/diagram.png')).toBe('../../attachments/diagram.png')
		expect(relativeUrl('index.html', 'attachments/a b.png')).toBe('./attachments/a%20b.png')
	})

	it('writes pages with a permalink to its folder', () => {
		expect(outFile('Guides/Setup.md', 'Home.md', 'setup')).toBe('setup/index.html')
		expect(pageLink('index.html', 'Guides/Setup.md', 'Home.md', undefined, 'setup')).toBe('./setup/')
	})
})
