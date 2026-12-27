/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageInfo } from './api.ts'

export interface TreeNode {
	key: string
	label: string
	depth: number
	/** The page for this node: a note, or a folder's folder note. */
	page?: PageInfo
	home: boolean
	children: TreeNode[]
}

/**
 * Builds the page tree from folders. A folder note (`Engineering.md` beside
 * the folder, or `Engineering/Engineering.md` inside it) becomes the page of
 * its folder node, like the Folder Notes plugin for Obsidian. When a folder
 * has both, the wiki's preferred convention wins and the other stays a page.
 */
export function buildTree(pages: PageInfo[], homePage: string | null, folderNotes: 'beside' | 'inside' = 'beside'): TreeNode[] {
	const root: TreeNode = { key: '', label: '', depth: -1, home: false, children: [] }
	const folders = new Map<string, TreeNode>([['', root]])

	const folderNode = (path: string): TreeNode => {
		const existing = folders.get(path)
		if (existing) {
			return existing
		}
		const parentPath = path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : ''
		const parent = folderNode(parentPath)
		const node: TreeNode = { key: `folder:${path}`, label: path.slice(path.lastIndexOf('/') + 1), depth: parent.depth + 1, home: false, children: [] }
		parent.children.push(node)
		folders.set(path, node)
		return node
	}

	const sorted = [...pages].sort((a, b) => a.path.localeCompare(b.path, undefined, { numeric: true, sensitivity: 'base' }))
	const folderPaths = new Set<string>()
	for (const page of sorted) {
		const parts = page.path.split('/')
		for (let i = 1; i < parts.length; i++) {
			folderPaths.add(parts.slice(0, i).join('/'))
		}
	}

	// Which page is each folder's note: collect candidates, then pick.
	const candidates = new Map<string, { inside?: PageInfo, beside?: PageInfo }>()
	for (const page of sorted) {
		const dir = page.path.includes('/') ? page.path.slice(0, page.path.lastIndexOf('/')) : ''
		const name = page.path.slice(page.path.lastIndexOf('/') + 1).replace(/\.md$/i, '')
		const dirName = dir.slice(dir.lastIndexOf('/') + 1)
		if (dir !== '' && name === dirName) {
			candidates.set(dir, { ...candidates.get(dir), inside: page })
		}
		const siblingFolder = dir === '' ? name : `${dir}/${name}`
		if (folderPaths.has(siblingFolder)) {
			candidates.set(siblingFolder, { ...candidates.get(siblingFolder), beside: page })
		}
	}
	const folderNoteOf = new Map<string, string>() // page path -> folder path
	for (const [folder, found] of candidates) {
		const chosen = folderNotes === 'inside' ? (found.inside ?? found.beside) : (found.beside ?? found.inside)
		if (chosen) {
			folderNoteOf.set(chosen.path, folder)
		}
	}

	for (const page of sorted) {
		const folder = folderNoteOf.get(page.path)
		if (folder !== undefined) {
			const node = folderNode(folder)
			node.page = page
			node.label = page.title
			continue
		}
		const dir = page.path.includes('/') ? page.path.slice(0, page.path.lastIndexOf('/')) : ''
		const parent = folderNode(dir)
		parent.children.push({ key: `page:${page.path}`, label: page.title, depth: parent.depth + 1, page, home: page.path === homePage, children: [] })
	}

	const sortChildren = (node: TreeNode) => {
		node.children.sort((a, b) => {
			if (a.home !== b.home) {
				return a.home ? -1 : 1
			}
			const aFolder = a.children.length > 0
			const bFolder = b.children.length > 0
			if (aFolder !== bFolder) {
				return aFolder ? -1 : 1
			}
			return a.label.localeCompare(b.label, undefined, { numeric: true, sensitivity: 'base' })
		})
		node.children.forEach(sortChildren)
	}
	sortChildren(root)
	return root.children
}
