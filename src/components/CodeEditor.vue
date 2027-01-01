<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div ref="host" class="nw-code-editor" :class="{ 'is-live': mode === 'live' }" />
</template>

<script setup lang="ts">
import { autocompletion, closeBrackets, closeBracketsKeymap, completionKeymap, startCompletion } from '@codemirror/autocomplete'
import { defaultKeymap, history, historyKeymap, indentWithTab, redo, undo } from '@codemirror/commands'
import { markdown, markdownLanguage } from '@codemirror/lang-markdown'
import { bracketMatching, syntaxHighlighting } from '@codemirror/language'
import { highlightSelectionMatches, searchKeymap } from '@codemirror/search'
import { Compartment, EditorState, type Extension } from '@codemirror/state'
import { EditorView, drawSelection, keymap, lineNumbers, placeholder } from '@codemirror/view'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { propertiesOpen } from '../composables/layoutPrefs.ts'
import { type FormatAction, formatSpec } from '../editor/format.ts'
import { frontmatterFolding, setFrontmatterFolded } from '../editor/frontmatterFold.ts'
import { frontmatterSyntax } from '../editor/frontmatterSyntax.ts'
import { linkCompletion, linkHover, type LinkSources } from '../editor/links.ts'
import { livePreview, setLivePreview } from '../editor/livePreview.ts'
import { nextcloudEditorTheme, nextcloudHighlightStyle } from '../editor/theme.ts'

const props = defineProps<{
	modelValue: string
	/** live: markup hidden away from the cursor; source: plain markdown with line numbers. */
	mode: 'live' | 'source'
	links: LinkSources
	fileUrl: (path: string) => string | null
	/** Extra CodeMirror extensions, for example from plugins. */
	extensions?: Extension[]
	/** Called for pasted or dropped files; returns the text to insert. */
	onFile?: (file: File) => Promise<string | null>
	placeholderText?: string
}>()

const emit = defineEmits<{
	'update:modelValue': [value: string]
	save: []
}>()

const host = ref<HTMLElement | null>(null)
const gutter = new Compartment()
let view: EditorView | null = null

async function insertFiles(files: FileList | File[]) {
	if (!props.onFile || !view) {
		return
	}
	for (const file of Array.from(files)) {
		const text = await props.onFile(file)
		if (text && view) {
			const { from, to } = view.state.selection.main
			view.dispatch({ changes: { from, to, insert: text }, selection: { anchor: from + text.length } })
		}
	}
}

onMounted(() => {
	view = new EditorView({
		parent: host.value!,
		state: EditorState.create({
			doc: props.modelValue,
			extensions: [
				gutter.of(props.mode === 'source' ? lineNumbers() : []),
				history(),
				drawSelection(),
				nextcloudEditorTheme,
				bracketMatching(),
				closeBrackets(),
				highlightSelectionMatches(),
				syntaxHighlighting(nextcloudHighlightStyle),
				markdown({ base: markdownLanguage, extensions: [frontmatterSyntax] }),
				frontmatterFolding((folded) => { propertiesOpen.value = !folded }),
				livePreview({ resolve: (target) => props.links.resolve(target), fileUrl: (path) => props.fileUrl(path) }),
				autocompletion({ override: [linkCompletion(props.links)] }),
				linkHover(props.links),
				EditorView.lineWrapping,
				placeholder(props.placeholderText ?? ''),
				keymap.of([
					{ key: 'Mod-s', preventDefault: true, run: () => { emit('save'); return true } },
					...closeBracketsKeymap,
					...defaultKeymap,
					...historyKeymap,
					...searchKeymap,
					...completionKeymap,
					indentWithTab,
				]),
				EditorView.updateListener.of((update) => {
					if (update.docChanged) {
						emit('update:modelValue', update.state.doc.toString())
					}
				}),
				EditorView.domEventHandlers({
					paste: (event) => {
						const files = event.clipboardData?.files
						if (files && files.length && props.onFile) {
							event.preventDefault()
							insertFiles(files)
							return true
						}
						return false
					},
					drop: (event) => {
						const files = event.dataTransfer?.files
						if (files && files.length && props.onFile) {
							event.preventDefault()
							insertFiles(files)
							return true
						}
						return false
					},
				}),
				...(props.extensions ?? []),
			],
		}),
	})
	view.dispatch({ effects: setLivePreview.of(props.mode === 'live') })
	setFrontmatterFolded(view, !propertiesOpen.value)
	view.focus()
})

/** Applies a toolbar action and keeps the keyboard open. */
function format(action: FormatAction | 'undo' | 'redo') {
	if (!view) {
		return
	}
	if (action === 'undo' || action === 'redo') {
		(action === 'undo' ? undo : redo)(view)
	} else {
		view.dispatch(view.state.update(formatSpec(view.state, action), { scrollIntoView: true, userEvent: 'input.format' }))
		if (action === 'link') {
			startCompletion(view)
		}
	}
	view.focus()
}

defineExpose({ format, insertFiles })

watch(() => props.mode, (mode) => {
	view?.dispatch({ effects: [setLivePreview.of(mode === 'live'), gutter.reconfigure(mode === 'source' ? lineNumbers() : [])] })
})

watch(() => props.modelValue, (value) => {
	if (view && value !== view.state.doc.toString()) {
		view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: value } })
		setFrontmatterFolded(view, !propertiesOpen.value)
	}
})

watch(propertiesOpen, (open) => {
	if (view) {
		setFrontmatterFolded(view, !open)
	}
})

onBeforeUnmount(() => {
	view?.destroy()
	view = null
})
</script>
