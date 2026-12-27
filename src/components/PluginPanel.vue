<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section class="nw-plugin-panel">
		<h3 v-if="panel.title">{{ panel.title }}</h3>
		<div ref="host" />
	</section>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { PageInfo, PluginHelpers } from '../plugins.ts'

const props = defineProps<{
	panel: { id: string, title: string, mount(el: HTMLElement, ctx: PageInfo & { helpers: PluginHelpers }): void | (() => void) }
	page: PageInfo
	helpers: PluginHelpers
}>()

const host = ref<HTMLElement | null>(null)
let cleanup: void | (() => void)

function mount() {
	if (typeof cleanup === 'function') {
		cleanup()
	}
	if (host.value) {
		host.value.replaceChildren()
		cleanup = props.panel.mount(host.value, { ...props.page, helpers: props.helpers })
	}
}

onMounted(mount)
watch(() => [props.page.path, props.page.mode, props.page.frontmatter], mount)
onBeforeUnmount(() => {
	if (typeof cleanup === 'function') {
		cleanup()
	}
})
</script>
