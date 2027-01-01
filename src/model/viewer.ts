/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
	AmbientLight,
	Box3,
	BufferGeometry,
	Color,
	DirectionalLight,
	LoadingManager,
	Mesh,
	MeshStandardMaterial,
	type Object3D,
	PerspectiveCamera,
	Scene,
	Vector3,
	WebGLRenderer,
} from 'three'
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js'
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js'
import { STLLoader } from 'three/examples/jsm/loaders/STLLoader.js'
import { modelFormat, siblingPath } from './paths.ts'

const RELATIVE = 'nextwiki-relative:'

export interface ModelViewerOptions {
	/** Wiki path of the model, for finding the files a .gltf points to. */
	path: string
	/** URL of the model itself. */
	url: string
	/** URL of another file in the wiki, or null when it can't be shown. */
	fileUrl: (path: string) => string | null
}

/**
 * Draws a glTF, GLB or STL model into a container, with orbit controls
 * (drag to turn, pinch or scroll to zoom). Returns a function that frees
 * the WebGL context; browsers only allow a few at a time.
 */
export async function mountModel(container: HTMLElement, options: ModelViewerOptions): Promise<() => void> {
	const format = modelFormat(options.path)
	if (format === null) {
		throw new Error('Not a 3D model')
	}
	const width = Math.max(container.clientWidth, 200)
	const height = Math.max(container.clientHeight, 200)

	const renderer = new WebGLRenderer({ antialias: true, alpha: true })
	renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2))
	renderer.setSize(width, height)
	container.appendChild(renderer.domElement)

	const scene = new Scene()
	scene.add(new AmbientLight(0xffffff, 1.2))
	const sun = new DirectionalLight(0xffffff, 2)
	sun.position.set(1, 2, 3)
	scene.add(sun)
	const fill = new DirectionalLight(0xffffff, 0.8)
	fill.position.set(-2, -1, -1)
	scene.add(fill)

	const camera = new PerspectiveCamera(45, width / height, 0.01, 1000)
	const controls = new OrbitControls(camera, renderer.domElement)
	controls.enableDamping = true

	let frame = 0
	let disposed = false
	const draw = () => {
		if (disposed) {
			return
		}
		frame = requestAnimationFrame(draw)
		controls.update()
		renderer.render(scene, camera)
	}

	const dispose = () => {
		disposed = true
		cancelAnimationFrame(frame)
		resize.disconnect()
		controls.dispose()
		scene.traverse((node) => {
			const mesh = node as Mesh
			mesh.geometry?.dispose()
			const materials = Array.isArray(mesh.material) ? mesh.material : mesh.material ? [mesh.material] : []
			for (const material of materials) {
				material.dispose()
			}
		})
		renderer.dispose()
		renderer.forceContextLoss()
		renderer.domElement.remove()
	}

	const resize = new ResizeObserver(() => {
		const w = Math.max(container.clientWidth, 200)
		const h = Math.max(container.clientHeight, 200)
		renderer.setSize(w, h)
		camera.aspect = w / h
		camera.updateProjectionMatrix()
	})
	resize.observe(container)

	try {
		const model = await load(format, options)
		scene.add(model)
		frameObject(model, camera, controls)
	} catch (e) {
		dispose()
		throw e
	}
	draw()
	return dispose
}

async function load(format: 'gltf' | 'stl', options: ModelViewerOptions): Promise<Object3D> {
	if (format === 'stl') {
		const geometry: BufferGeometry = await new STLLoader().loadAsync(options.url)
		geometry.computeVertexNormals()
		const material = new MeshStandardMaterial({
			color: geometry.hasAttribute('color') ? 0xffffff : new Color(0x9aa5b1),
			vertexColors: geometry.hasAttribute('color'),
			metalness: 0.1,
			roughness: 0.7,
		})
		return new Mesh(geometry, material)
	}
	// A .gltf names its buffers and textures relative to itself, but the
	// model's URL is a query string, so the loader can't resolve them. Give
	// it a marker as the base, then map marked paths to the wiki's file URLs.
	// Absolute and data: URIs keep their own URL; unknown files load nothing.
	const manager = new LoadingManager()
	manager.setURLModifier((url) => {
		if (!url.startsWith(RELATIVE)) {
			return url
		}
		const sibling = siblingPath(options.path, url.slice(RELATIVE.length))
		return (sibling && options.fileUrl(sibling)) || 'data:,'
	})
	const gltf = await new GLTFLoader(manager).setResourcePath(RELATIVE).loadAsync(options.url)
	return gltf.scene
}

/** Moves the camera so the whole model fits, looking at its centre. */
function frameObject(object: Object3D, camera: PerspectiveCamera, controls: OrbitControls): void {
	const box = new Box3().setFromObject(object)
	if (box.isEmpty()) {
		camera.position.set(0, 0, 5)
		return
	}
	const size = box.getSize(new Vector3()).length()
	const centre = box.getCenter(new Vector3())
	const distance = size / (2 * Math.tan((camera.fov * Math.PI) / 360))
	camera.near = size / 100
	camera.far = size * 100
	camera.position.copy(centre).add(new Vector3(0.6, 0.4, 1).normalize().multiplyScalar(distance * 1.1))
	camera.updateProjectionMatrix()
	controls.target.copy(centre)
	controls.update()
}
