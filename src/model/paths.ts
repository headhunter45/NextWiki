/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** 3D model files the wiki shows in a viewer. */
export const MODEL_EXT = /\.(glb|gltf|stl)$/i

export function modelFormat(path: string): 'gltf' | 'stl' | null {
	const match = MODEL_EXT.exec(path)
	if (!match) {
		return null
	}
	return match[1].toLowerCase() === 'stl' ? 'stl' : 'gltf'
}

/**
 * The wiki path of a file a .gltf refers to, relative to the model's
 * folder, or null for absolute URLs and paths that leave the wiki.
 */
export function siblingPath(modelPath: string, uri: string): string | null {
	if (/^[a-z][a-z0-9+.-]*:/i.test(uri) || uri.startsWith('/')) {
		return null
	}
	let decoded: string
	try {
		decoded = decodeURIComponent(uri.split(/[?#]/)[0])
	} catch {
		return null
	}
	const parts = modelPath.split('/').slice(0, -1)
	for (const segment of decoded.split('/')) {
		if (segment === '' || segment === '.') {
			continue
		}
		if (segment === '..') {
			if (parts.length === 0) {
				return null
			}
			parts.pop()
		} else {
			parts.push(segment)
		}
	}
	return parts.join('/') || null
}
