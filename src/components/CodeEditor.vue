<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div ref="host" class="nw-code-editor" />
</template>

<script setup lang="ts">
import { autocompletion, closeBrackets, closeBracketsKeymap, completionKeymap, type CompletionContext, type CompletionResult } from '@codemirror/autocomplete'
import { defaultKeymap, history, historyKeymap, indentWithTab } from '@codemirror/commands'
import { markdown, markdownLanguage } from '@codemirror/lang-markdown'
import { bracketMatching, defaultHighlightStyle, syntaxHighlighting } from '@codemirror/language'
import { highlightSelectionMatches, searchKeymap } from '@codemirror/search'
import { EditorState } from '@codemirror/state'
import { EditorView, drawSelection, keymap, lineNumbers, placeholder } from '@codemirror/view'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps<{
	modelValue: string
	/** Page names offered after typing `[[`. */
	linkTargets: () => Array<{ label: string, detail?: string }>
	/** Called for pasted or dropped files; returns the text to insert. */
	onFile?: (file: File) => Promise<string | null>
	placeholderText?: string
}>()

const emit = defineEmits<{
	'update:modelValue': [value: string]
	save: []
}>()

const host = ref<HTMLElement | null>(null)
let view: EditorView | null = null

function wikilinkCompletion(context: CompletionContext): CompletionResult | null {
	const before = context.matchBefore(/!?\[\[[^\]\n]*/)
	if (!before) {
		return null
	}
	const start = before.from + before.text.indexOf('[[') + 2
	return {
		from: start,
		options: props.linkTargets().map((target) => ({
			label: target.label,
			detail: target.detail,
			apply: `${target.label}]]`,
		})),
		validFor: /^[^\]\n]*$/,
	}
}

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
				lineNumbers(),
				history(),
				drawSelection(),
				bracketMatching(),
				closeBrackets(),
				highlightSelectionMatches(),
				syntaxHighlighting(defaultHighlightStyle, { fallback: true }),
				markdown({ base: markdownLanguage }),
				autocompletion({ override: [wikilinkCompletion] }),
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
			],
		}),
	})
	view.focus()
})

watch(() => props.modelValue, (value) => {
	if (view && value !== view.state.doc.toString()) {
		view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: value } })
	}
})

onBeforeUnmount(() => {
	view?.destroy()
	view = null
})
</script>
