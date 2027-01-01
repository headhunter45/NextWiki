/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { modelFormat, siblingPath } from '../../src/model/paths.ts'
import { renderMarkdown } from '../../src/render/index.ts'

describe('3D models', () => {
	it('knows which files are models', () => {
		expect(modelFormat('Assets/ship.GLB')).toBe('gltf')
		expect(modelFormat('Assets/ship.gltf')).toBe('gltf')
		expect(modelFormat('Assets/part.stl')).toBe('stl')
		expect(modelFormat('Assets/ship.obj')).toBeNull()
	})

	it('finds the files a .gltf points to, inside the wiki only', () => {
		expect(siblingPath('Assets/Ships/ship.gltf', 'ship.bin')).toBe('Assets/Ships/ship.bin')
		expect(siblingPath('Assets/Ships/ship.gltf', '../textures/hull%20base.png')).toBe('Assets/textures/hull base.png')
		expect(siblingPath('ship.gltf', '../../etc/passwd')).toBeNull()
		expect(siblingPath('ship.gltf', 'https://example.com/x.bin')).toBeNull()
		expect(siblingPath('ship.gltf', '/x.bin')).toBeNull()
	})

	it('renders a model embed as a viewer slot with a download link', async () => {
		const { html } = await renderMarkdown('![[ship.glb]]', {
			path: 'Home.md',
			files: ['Home.md', 'Assets/ship.glb'],
			pageHref: (path) => `/w/1/${path}`,
			fileUrl: (path) => `/file?path=${encodeURIComponent(path)}`,
		})
		expect(html).toContain('<div class="nw-model" data-path="Assets/ship.glb">')
		expect(html).toContain('href="/file?path=Assets%2Fship.glb"')
		expect(html).not.toContain('<p><div')
	})
})
