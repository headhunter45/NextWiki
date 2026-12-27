<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-diff">
		<p v-if="!changed" class="nw-muted">
			{{ t('nextwiki', 'No differences.') }}
		</p>
		<pre v-else><template v-for="(part, i) in parts" :key="i"><span v-if="part.collapsed" class="nw-diff-skip">{{ n('nextwiki', '… {count} unchanged line …', '… {count} unchanged lines …', part.count, { count: part.count }) }}
</span><span v-else :class="part.added ? 'nw-diff-add' : part.removed ? 'nw-diff-del' : 'nw-diff-same'">{{ part.text }}</span></template></pre>
	</div>
</template>

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import { diffLines } from 'diff'
import { computed } from 'vue'

const props = defineProps<{ before: string, after: string }>()

interface Part {
	text: string
	added?: boolean
	removed?: boolean
	collapsed?: boolean
	count: number
}

const CONTEXT = 3

const parts = computed<Part[]>(() => {
	const out: Part[] = []
	for (const change of diffLines(props.before, props.after)) {
		const lines = change.value.replace(/\n$/, '').split('\n')
		if (change.added || change.removed) {
			const prefix = change.added ? '+ ' : '- '
			out.push({ text: `${lines.map((l) => prefix + l).join('\n')}\n`, added: change.added, removed: change.removed, count: lines.length })
			continue
		}
		// Keep a few lines of context around changes and collapse the rest.
		if (lines.length > CONTEXT * 2 + 1) {
			out.push({ text: `${lines.slice(0, CONTEXT).map((l) => `  ${l}`).join('\n')}\n`, count: CONTEXT })
			out.push({ text: '', collapsed: true, count: lines.length - CONTEXT * 2 })
			out.push({ text: `${lines.slice(-CONTEXT).map((l) => `  ${l}`).join('\n')}\n`, count: CONTEXT })
		} else {
			out.push({ text: `${lines.map((l) => `  ${l}`).join('\n')}\n`, count: lines.length })
		}
	}
	// Trim collapsed context at the very start and end.
	if (out[0] && !out[0].added && !out[0].removed && out[1]?.collapsed) {
		out.shift()
	}
	if (out.length > 1 && !out[out.length - 1].added && !out[out.length - 1].removed && out[out.length - 2]?.collapsed) {
		out.pop()
	}
	return out
})

const changed = computed(() => props.before !== props.after)
</script>
