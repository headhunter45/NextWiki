<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-markdown-wrapper">
		<NcNoteCard v-if="frontmatterError" type="warning" :text="t('nextwiki', 'The properties at the top of this page are not valid YAML: {error}', { error: frontmatterError })" />
		<!-- eslint-disable-next-line vue/no-v-html -- sanitized by the renderer -->
		<div ref="root" class="nw-markdown" @click="onClick" v-html="html" />
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { type App, createApp, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { generateUrl } from '@nextcloud/router'
import { type Heading, type RenderContext, renderMarkdown } from '../render/index.ts'
import type { DataRecord } from '../render/bases/data.ts'
import { type PageInfo, type PluginHelpers, onPluginsChanged, sectionRenderers } from '../plugins.ts'
import { runProtocolLink } from '../protocol.ts'
import { runObsidianProcessors } from '../obsidian/registry.ts'
import BaseView from './BaseView.vue'

const props = defineProps<{
	markdown: string
	context: RenderContext
	/** Wiki for Bases views; omitted on public pages. */
	baseRows?: () => import('../render/bases/engine.ts').BaseRow[]
	loadBase?: (path: string) => Promise<string>
	baseLink?: (path: string) => string
	/** URL prefix handled by the router; links under it don't reload the page. */
	routerBase?: string
	/** Loads a CSV or JSON data file for bases with a `source:`. */
	loadData?: (path: string, pointer: string) => Promise<DataRecord[]>
	/** What plugins get to know about the page; plugins don't run without it. */
	page?: Omit<PageInfo, 'frontmatter'>
	/** Plugin helpers for this page. */
	helpers?: PluginHelpers
}>()

const emit = defineEmits<{
	rendered: [result: { frontmatter: Record<string, unknown>, headings: Heading[] }]
}>()

const router = useRouter()
const root = ref<HTMLElement | null>(null)
const html = ref('')
const frontmatterError = ref<string | undefined>()
let renderId = 0
let mounted: App[] = []
let cleanups: Array<() => void> = []
let lastFrontmatter: Record<string, unknown> = {}

async function render() {
	const id = ++renderId
	const result = await renderMarkdown(props.markdown, props.context)
	if (id !== renderId) {
		return // A newer render started meanwhile.
	}
	unmountWidgets()
	html.value = result.html
	lastFrontmatter = result.frontmatter
	frontmatterError.value = result.frontmatterError
	emit('rendered', { frontmatter: result.frontmatter, headings: result.headings })
	await nextTick()
	mountWidgets()
}

function unmountWidgets() {
	for (const app of mounted) {
		app.unmount()
	}
	mounted = []
	for (const cleanup of cleanups) {
		try {
			cleanup()
		} catch {
			// A plugin's cleanup failing shouldn't stop the others.
		}
	}
	cleanups = []
}

/**
 * Draws embedded 3D models once they scroll into view. The viewer and
 * three.js load only then, so pages without models don't pay for them.
 */
function mountModels(el: HTMLElement) {
	const nodes = Array.from(el.querySelectorAll<HTMLElement>('.nw-model'))
	if (!nodes.length) {
		return
	}
	const start = (node: HTMLElement) => {
		const path = node.dataset.path ?? ''
		const url = props.context.fileUrl(path)
		if (!url) {
			return
		}
		const stage = document.createElement('div')
		stage.className = 'nw-model-stage'
		node.prepend(stage)
		node.classList.add('is-loading')
		let stop: (() => void) | null = null
		let gone = false
		cleanups.push(() => {
			gone = true
			stop?.()
		})
		import('../model/viewer.ts')
			.then(({ mountModel }) => mountModel(stage, { path, url, fileUrl: (p) => props.context.fileUrl(p) }))
			.then((dispose) => {
				if (gone) {
					dispose()
				} else {
					stop = dispose
				}
				node.classList.remove('is-loading')
			})
			.catch((e) => {
				node.classList.remove('is-loading')
				stage.remove()
				const note = document.createElement('p')
				note.className = 'nw-model-error'
				note.textContent = t('nextwiki', 'This model could not be shown: {error}', { error: e instanceof Error ? e.message : String(e) })
				node.prepend(note)
			})
	}
	if (typeof IntersectionObserver === 'undefined') {
		nodes.forEach(start)
		return
	}
	const observer = new IntersectionObserver((entries) => {
		for (const entry of entries) {
			if (entry.isIntersecting) {
				observer.unobserve(entry.target)
				start(entry.target as HTMLElement)
			}
		}
	}, { rootMargin: '200px' })
	nodes.forEach((node) => observer.observe(node))
	cleanups.push(() => observer.disconnect())
}

function mountWidgets() {
	const el = root.value
	if (!el) {
		return
	}
	if (props.baseRows) {
		for (const node of el.querySelectorAll<HTMLElement>('.nw-base')) {
			const app = createApp(BaseView, {
				source: node.dataset.baseSource ? decodeURIComponent(node.dataset.baseSource) : undefined,
				path: node.dataset.basePath || undefined,
				view: node.dataset.baseView || undefined,
				thisPath: props.context.path,
				rows: props.baseRows,
				loadBase: props.loadBase,
				loadData: props.loadData,
				fileUrl: (path: string) => props.context.fileUrl(path),
				link: props.baseLink ?? ((path: string) => props.context.pageHref(path)),
				helpers: props.helpers,
			})
			app.mount(node)
			mounted.push(app)
		}
	}
	if (props.page && props.helpers) {
		const renderers = sectionRenderers(props.page.mode)
		for (const node of el.querySelectorAll<HTMLElement>('.nw-plugin-section')) {
			const renderer = renderers.find((r) => r.id === node.dataset.plugin)
			const source = decodeURIComponent(node.dataset.source ?? '')
			if (!renderer) {
				const pre = document.createElement('pre')
				pre.textContent = source
				node.replaceChildren(pre)
				continue
			}
			try {
				const cleanup = renderer.mount(node, {
					...props.page,
					frontmatter: lastFrontmatter,
					source,
					lineStart: Number(node.dataset.lineStart ?? 0),
					lineEnd: Number(node.dataset.lineEnd ?? 0),
					helpers: props.helpers,
				})
				if (typeof cleanup === 'function') {
					cleanups.push(cleanup)
				}
			} catch (e) {
				node.textContent = t('nextwiki', 'The {plugin} plugin could not show this part: {error}', { plugin: renderer.id, error: e instanceof Error ? e.message : String(e) })
			}
		}
	}
	mountModels(el)
	// Obsidian community plugins' code block and post processors.
	cleanups.push(runObsidianProcessors(el, props.context.path, lastFrontmatter))
	const diagrams = el.querySelectorAll<HTMLElement>('pre.mermaid')
	if (diagrams.length) {
		import('mermaid').then(({ default: mermaid }) => {
			mermaid.initialize({ startOnLoad: false, securityLevel: 'strict', theme: document.body.matches('[data-theme-dark], [data-themes*="dark"]') ? 'dark' : 'default' })
			return mermaid.run({ nodes: Array.from(diagrams) })
		}).catch(() => undefined)
	}
}

/** Follow internal links inside the app instead of reloading the page. */
function onClick(event: MouseEvent) {
	if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
		return
	}
	const anchor = (event.target as HTMLElement).closest('a')
	if (!anchor || anchor.target === '_blank') {
		return
	}
	const href = anchor.getAttribute('href')
	if (href && href.toLowerCase().startsWith('obsidian://')) {
		event.preventDefault()
		runProtocolLink(href, props.helpers)
		return
	}
	const appBase = props.routerBase ?? generateUrl('/apps/nextwiki/')
	if (href && href.startsWith(appBase) && !href.includes('/api/')) {
		event.preventDefault()
		router.push(href.slice(appBase.length - 1))
	}
}

watch(() => [props.markdown, props.context.path, props.context.files], render, { immediate: true })
const stopListening = onPluginsChanged(() => render())
onBeforeUnmount(() => {
	stopListening()
	unmountWidgets()
})
</script>
