/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (path: string) => `/index.php${path}` }))
const post = vi.fn()
const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args: unknown[]) => get(...args), post: (...args: unknown[]) => post(...args) } }))

const store = await import('../../src/publicStore.ts')

describe('share link sites', () => {
	it('starts locked without asking the server, then unlocks', async () => {
		await store.loadSite('abc', 'l', true)
		expect(store.site.locked).toBe(true)
		expect(get).not.toHaveBeenCalled()
		expect(store.apiBase()).toBe('/index.php/apps/nextwiki/api/link/abc')
		expect(store.siteBase()).toBe('/index.php/apps/nextwiki/l/abc/')

		post.mockRejectedValueOnce({ response: { status: 403 } })
		expect(await store.unlock('guess')).toBe(false)

		post.mockResolvedValueOnce({ data: { unlocked: true } })
		get.mockResolvedValueOnce({ data: { wiki: { title: 'Docs', homePage: null }, pages: [], files: [] } })
		expect(await store.unlock('secret')).toBe(true)
		expect(store.site.locked).toBe(false)
		expect(store.site.title).toBe('Docs')
	})

	it('keeps the public site paths', async () => {
		get.mockResolvedValueOnce({ data: { wiki: { title: 'Site', homePage: null }, pages: [], files: [] } })
		await store.loadSite('docs')
		expect(store.apiBase()).toBe('/index.php/apps/nextwiki/api/public/docs')
		expect(store.siteBase()).toBe('/index.php/apps/nextwiki/s/docs/')
	})
})
