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

async function render() {
	const id = ++renderId
	const result = await renderMarkdown(props.markdown, props.context)
	if (id !== renderId) {
		return // A newer render started meanwhile.
	}
	unmountWidgets()
	html.value = result.html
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
				link: props.baseLink ?? ((path: string) => props.context.pageHref(path)),
			})
			app.mount(node)
			mounted.push(app)
		}
	}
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
	const appBase = props.routerBase ?? generateUrl('/apps/nextwiki/')
	if (href && href.startsWith(appBase) && !href.includes('/api/')) {
		event.preventDefault()
		router.push(href.slice(appBase.length - 1))
	}
}

watch(() => [props.markdown, props.context.path, props.context.files], render, { immediate: true })
onBeforeUnmount(unmountWidgets)
</script>
