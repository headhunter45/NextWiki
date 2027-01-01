<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<form v-if="site.loaded && site.locked" class="nw-public-unlock" @submit.prevent="submit">
		<h1>{{ t('nextwiki', 'Protected wiki') }}</h1>
		<p>{{ t('nextwiki', 'This link is protected with a password.') }}</p>
		<NcPasswordField v-model="password" :label="t('nextwiki', 'Password')" autocomplete="current-password" />
		<p v-if="wrong" class="nw-public-error">
			{{ t('nextwiki', 'That password is not right.') }}
		</p>
		<NcButton type="submit" variant="primary" :disabled="busy || !password">
			{{ t('nextwiki', 'Open') }}
		</NcButton>
	</form>
	<div v-else class="nw-public">
		<nav class="nw-public-nav" :aria-label="t('nextwiki', 'Pages')">
			<RouterLink class="nw-public-title" to="/">
				{{ site.title || title }}
			</RouterLink>
			<PublicTreeNode v-for="node in tree" :key="node.key" :node="node" />
		</nav>
		<main class="nw-public-main">
			<RouterView v-if="site.loaded" />
		</main>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import { computed, onMounted, ref } from 'vue'
import PublicTreeNode from './components/PublicTreeNode.vue'
import { loadSite, site, treePages, unlock } from './publicStore.ts'
import { buildTree } from './tree.ts'

const props = withDefaults(defineProps<{ slug: string, title: string, kind?: 's' | 'l', locked?: boolean }>(), { kind: 's', locked: false })

const tree = computed(() => buildTree(treePages(), site.homePage))

const password = ref('')
const wrong = ref(false)
const busy = ref(false)

async function submit() {
	busy.value = true
	wrong.value = false
	try {
		wrong.value = !(await unlock(password.value))
	} catch {
		site.error = t('nextwiki', 'This wiki is not available.')
	} finally {
		busy.value = false
	}
}

onMounted(() => loadSite(props.slug, props.kind, props.locked))
</script>
