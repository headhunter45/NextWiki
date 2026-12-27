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
 * Builds the page tree from folders. A folder note (`Engineering/Engineering.md`
 * or `Engineering.md` beside the folder) becomes the page of its folder node,
 * like the Folder Notes plugin for Obsidian.
 */
export function buildTree(pages: PageInfo[], homePage: string | null): TreeNode[] {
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

	for (const page of sorted) {
		const dir = page.path.includes('/') ? page.path.slice(0, page.path.lastIndexOf('/')) : ''
		const name = page.path.slice(page.path.lastIndexOf('/') + 1).replace(/\.md$/i, '')
		const dirName = dir.slice(dir.lastIndexOf('/') + 1)
		// Folder note inside its folder.
		if (dir !== '' && name === dirName) {
			const node = folderNode(dir)
			node.page = page
			node.label = page.title
			continue
		}
		// Folder note beside its folder.
		const siblingFolder = dir === '' ? name : `${dir}/${name}`
		if (folderPaths.has(siblingFolder) && !folders.get(siblingFolder)?.page) {
			const node = folderNode(siblingFolder)
			node.page = page
			node.label = page.title
			continue
		}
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
