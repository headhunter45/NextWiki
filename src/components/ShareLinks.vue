<!--
  - SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-share-links">
		<p class="nw-muted">
			{{ t('nextwiki', 'A share link shows the published pages of the whole wiki or one folder to anyone who has the link, even when the public site is off. It never shows the working copy. Add a password or an expiry date to limit who can read it.') }}
		</p>
		<ul v-if="links.length" class="nw-share-link-list">
			<li v-for="link in links" :key="link.token" :class="{ expired: link.expired }">
				<div class="nw-share-link-text">
					<strong>{{ link.label || (link.folder ? link.folder : t('nextwiki', 'Whole wiki')) }}</strong>
					<span class="nw-muted">
						{{ [
							link.folder ? t('nextwiki', 'Folder {folder}', { folder: link.folder }) : t('nextwiki', 'Whole wiki'),
							link.hasPassword ? t('nextwiki', 'password') : t('nextwiki', 'no password'),
							link.expired ? t('nextwiki', 'expired') : link.expiresAt ? t('nextwiki', 'until {date}', { date: absolute(link.expiresAt) }) : t('nextwiki', 'no expiry'),
						].join(' · ') }}
					</span>
				</div>
				<NcButton variant="tertiary" :aria-label="t('nextwiki', 'Copy link')" :disabled="link.expired" @click="copy(link.token)">
					<template #icon>
						<ContentCopyIcon :size="20" />
					</template>
				</NcButton>
				<NcButton variant="tertiary" :aria-label="t('nextwiki', 'Remove link')" :disabled="busy" @click="remove(link.token)">
					<template #icon>
						<DeleteIcon :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>
		<details class="nw-share-link-new" :open="adding" @toggle="adding = ($event.target as HTMLDetailsElement).open">
			<summary>{{ t('nextwiki', 'New share link') }}</summary>
			<NcSelect v-model="folder" :options="folderOptions" :input-label="t('nextwiki', 'Folder')" :placeholder="t('nextwiki', 'Whole wiki')" :clearable="true" />
			<NcTextField v-model="label" :label="t('nextwiki', 'Name (only you see it)')" />
			<NcPasswordField v-model="password" :label="t('nextwiki', 'Password (optional)')" autocomplete="new-password" />
			<NcDateTimePickerNative id="nw-share-expiry" v-model="expires" type="date" :label="t('nextwiki', 'Expires (optional)')" />
			<NcButton variant="primary" :disabled="busy" @click="create">
				{{ t('nextwiki', 'Create link') }}
			</NcButton>
		</details>
		<NcNoteCard v-if="error" type="error" :text="error" />
	</div>
</template>

<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref } from 'vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import { api, type ShareLink } from '../api.ts'
import { state } from '../store.ts'
import { absolute } from '../time.ts'

const props = defineProps<{ wikiId: number }>()

const links = ref<ShareLink[]>([])
const adding = ref(false)
const folder = ref<string | null>(null)
const label = ref('')
const password = ref('')
const expires = ref<Date | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)

const folderOptions = computed(() => {
	const folders = new Set<string>()
	for (const page of state.current?.pages ?? []) {
		const parts = page.path.split('/').slice(0, -1)
		for (let i = 1; i <= parts.length; i++) {
			folders.add(parts.slice(0, i).join('/'))
		}
	}
	return [...folders].sort()
})

onMounted(async () => {
	try {
		links.value = (await api.shareLinks(props.wikiId)).links
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	}
})

function url(token: string): string {
	return window.location.origin + generateUrl(`/apps/nextwiki/l/${token}`)
}

async function copy(token: string) {
	try {
		await navigator.clipboard.writeText(url(token))
		showSuccess(t('nextwiki', 'Link copied'))
	} catch {
		showError(url(token))
	}
}

async function create() {
	busy.value = true
	error.value = null
	try {
		// The link stops working at the end of the chosen day.
		const expiresAt = expires.value ? Math.floor(new Date(expires.value).setHours(23, 59, 59, 0) / 1000) : null
		const result = await api.createShareLink(props.wikiId, folder.value ?? '', label.value, password.value || null, expiresAt)
		links.value = result.links
		folder.value = null
		label.value = ''
		password.value = ''
		expires.value = null
		adding.value = false
		await copy(result.token)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}

async function remove(token: string) {
	busy.value = true
	error.value = null
	try {
		links.value = (await api.deleteShareLink(props.wikiId, token)).links
		showSuccess(t('nextwiki', 'Link removed. It no longer opens.'))
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.nw-share-link-list { margin: 8px 0; }
.nw-share-link-list li { display: flex; align-items: center; gap: 8px; padding: 4px 0; border-bottom: 1px solid var(--color-border); }
.nw-share-link-list li.expired { opacity: 0.6; }
.nw-share-link-text { flex: 1; display: flex; flex-direction: column; min-width: 0; }
.nw-share-link-new { margin-top: 8px; }
.nw-share-link-new[open] { display: flex; flex-direction: column; gap: 8px; }
.nw-share-link-new summary { cursor: pointer; font-weight: bold; }
</style>
