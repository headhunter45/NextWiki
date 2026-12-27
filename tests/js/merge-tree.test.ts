/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import type { PageInfo } from '../../src/api.ts'
import { threeWayMerge } from '../../src/merge.ts'
import { buildTree } from '../../src/tree.ts'

describe('threeWayMerge', () => {
	const base = 'one\ntwo\nthree\nfour\nfive'

	it('merges edits to different parts without conflicts', () => {
		const out = threeWayMerge(base, 'ONE\ntwo\nthree\nfour\nfive', 'one\ntwo\nthree\nfour\nFIVE')
		expect(out).toEqual({ text: 'ONE\ntwo\nthree\nfour\nFIVE', conflicts: 0 })
	})

	it('marks lines both sides changed', () => {
		const out = threeWayMerge(base, 'one\nmine\nthree\nfour\nfive', 'one\ntheirs\nthree\nfour\nfive')
		expect(out.conflicts).toBe(1)
		expect(out.text).toContain('<<<<<<< your version\nmine\n=======\ntheirs\n>>>>>>> saved version')
	})

	it('takes the other side when only one changed', () => {
		expect(threeWayMerge(base, base, 'changed').text).toBe('changed')
		expect(threeWayMerge(base, 'changed', base).text).toBe('changed')
	})
})

function page(path: string, title?: string): PageInfo {
	return {
		id: path.length, wikiId: 1, fileId: 1, path, name: path, title: title ?? path.replace(/^.*\//, '').replace(/\.md$/, ''),
		frontmatter: null, tags: [], links: [], size: 0, mtime: 0, headRevId: 1, publishedRevId: null, publishedAt: null,
		publishedBy: null, publishedTitle: null, publishFlag: null, publishedPath: null, unpublishedChanges: true, pendingChange: 'new', deleted: false,
	}
}

describe('buildTree', () => {
	it('nests folders, uses folder notes and puts the home page first', () => {
		const tree = buildTree([
			page('Zeta.md'),
			page('Home.md'),
			page('Engineering/Engineering.md', 'Engineering team'),
			page('Engineering/Onboarding.md'),
			page('Sales.md'),
			page('Sales/Leads.md'),
		], 'Home.md')
		expect(tree.map((n) => n.label)).toEqual(['Home', 'Engineering team', 'Sales', 'Zeta'])
		const engineering = tree[1]
		expect(engineering.page?.path).toBe('Engineering/Engineering.md')
		expect(engineering.children.map((n) => n.label)).toEqual(['Onboarding'])
		expect(tree[2].page?.path).toBe('Sales.md')
		expect(tree[2].children.map((n) => n.label)).toEqual(['Leads'])
	})

	it('prefers folder notes beside the folder, or inside when set', () => {
		const pages = [page('Engineering.md', 'Beside'), page('Engineering/Engineering.md', 'Inside'), page('Engineering/Onboarding.md')]
		const beside = buildTree(pages, null)
		expect(beside[0].page?.path).toBe('Engineering.md')
		expect(beside[0].children.map((n) => n.label)).toEqual(['Inside', 'Onboarding'])
		const inside = buildTree(pages, null, 'inside')
		expect(inside.find((n) => n.children.length)?.page?.path).toBe('Engineering/Engineering.md')
		expect(inside.map((n) => n.label)).toContain('Beside')
	})
})
