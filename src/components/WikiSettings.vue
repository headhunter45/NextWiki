<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog :name="t('nextwiki', 'Wiki settings')" size="normal" :open="true" @update:open="!$event && emit('close')">
		<div class="nw-settings">
			<NcTextField v-model="title" :label="t('nextwiki', 'Title')" />
			<NcSelect
				v-model="homePage"
				:options="pageOptions"
				:input-label="t('nextwiki', 'Home page')"
				:placeholder="t('nextwiki', 'None')"
				:clearable="true" />

			<h3>{{ t('nextwiki', 'Pages and data') }}</h3>
			<NcCheckboxRadioSwitch v-model="folderNotes" value="beside" name="folder-notes" type="radio">
				{{ t('nextwiki', 'A folder\'s page sits beside it (Engineering.md next to Engineering/)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="folderNotes" value="inside" name="folder-notes" type="radio">
				{{ t('nextwiki', 'A folder\'s page sits inside it (Engineering/Engineering.md)') }}
			</NcCheckboxRadioSwitch>
			<NcSelect
				v-model="propertyFiles"
				:options="dataFileOptions"
				:multiple="true"
				:input-label="t('nextwiki', 'Property files')"
				:placeholder="t('nextwiki', 'None')" />
			<p class="nw-muted">
				{{ t('nextwiki', 'CSV or JSON files with a "file" column. Each row adds properties to the file it names, so 3D models, audio and images show up in Bases.') }}
			</p>

			<h3>{{ t('nextwiki', 'Plugin scripts') }}</h3>
			<p class="nw-muted">
				{{ t('nextwiki', 'Some plugins load a script from the wiki folder, such as custom directives. A script only runs after an editor approves it, and a changed script needs approving again.') }}
			</p>
			<ul v-if="Object.keys(wiki.settings?.approvedScripts ?? {}).length" class="nw-approved-scripts">
				<li v-for="(hash, path) in wiki.settings.approvedScripts" :key="path">
					<code>{{ path }}</code> <span class="nw-muted">{{ hash.slice(0, 12) }}</span>
				</li>
			</ul>
			<div class="nw-settings-row">
				<NcSelect v-model="scriptPath" :options="scriptOptions" :input-label="t('nextwiki', 'Review a script')" :placeholder="t('nextwiki', 'Pick a .js file')" />
				<NcButton :disabled="!scriptPath || busy" @click="reviewScript">
					{{ t('nextwiki', 'Review') }}
				</NcButton>
			</div>
			<div v-if="scriptReview" class="nw-script-review">
				<pre>{{ scriptReview.preview }}</pre>
				<NcButton variant="primary" :disabled="busy" @click="approveScript">
					{{ t('nextwiki', 'Approve this version') }}
				</NcButton>
			</div>

			<h3>{{ t('nextwiki', 'Public site') }}</h3>
			<p class="nw-muted">
				{{ t('nextwiki', 'Anyone with the link can read published pages that are public. Only the published version of a page is shown, never the working copy.') }}
			</p>
			<NcTextField v-model="slug" :label="t('nextwiki', 'Public address')" :helper-text="publicUrlPreview" />
			<NcCheckboxRadioSwitch v-model="publicEnabled" type="switch">
				{{ t('nextwiki', 'Public site on') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="publishDefault" value="opt-in" name="publish-default" type="radio">
				{{ t('nextwiki', 'Only pages with "publish: true" in their properties are public') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="publishDefault" value="all" name="publish-default" type="radio">
				{{ t('nextwiki', 'All published pages are public, except those with "publish: false"') }}
			</NcCheckboxRadioSwitch>

			<NcNoteCard v-if="error" type="error" :text="error" />

			<h3>{{ t('nextwiki', 'Maintenance') }}</h3>
			<div class="nw-settings-row">
				<NcButton :disabled="busy" @click="reindex">
					{{ t('nextwiki', 'Re-read all pages') }}
				</NcButton>
				<span class="nw-muted">{{ reindexResult }}</span>
			</div>
			<div class="nw-settings-row">
				<NcButton variant="error" :disabled="busy" @click="confirmRemove = true">
					{{ t('nextwiki', 'Remove this wiki') }}
				</NcButton>
				<span class="nw-muted">{{ t('nextwiki', 'Your files stay where they are. Page history and drafts are deleted.') }}</span>
			</div>
			<NcNoteCard v-if="confirmRemove" type="warning">
				<p>{{ t('nextwiki', 'Remove "{title}"? The page history and published versions cannot be brought back.', { title: wiki.title }) }}</p>
				<div class="nw-note-actions">
					<NcButton variant="error" @click="remove">
						{{ t('nextwiki', 'Remove wiki and history') }}
					</NcButton>
					<NcButton @click="confirmRemove = false">
						{{ t('nextwiki', 'Keep it') }}
					</NcButton>
				</div>
			</NcNoteCard>
		</div>
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('nextwiki', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="busy" @click="save">
				{{ t('nextwiki', 'Save settings') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { showSuccess } from '@nextcloud/dialogs'
import { n, t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, type Wiki } from '../api.ts'
import { loadWikis, openWiki, state } from '../store.ts'

const props = defineProps<{ wiki: Wiki }>()
const emit = defineEmits<{ close: [] }>()
const router = useRouter()

const title = ref(props.wiki.title)
const homePage = ref<string | null>(props.wiki.homePage)
const slug = ref(props.wiki.publicSlug ?? '')
const publicEnabled = ref(props.wiki.publicEnabled)
const publishDefault = ref<'opt-in' | 'all'>(props.wiki.publishDefault)
const folderNotes = ref<'beside' | 'inside'>(props.wiki.settings?.folderNotes ?? 'beside')
const propertyFiles = ref<string[]>(props.wiki.settings?.propertyFiles ?? [])
const scriptPath = ref<string | null>(null)
const scriptReview = ref<{ path: string, hash: string, preview: string } | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)
const reindexResult = ref('')
const confirmRemove = ref(false)

const dataFileOptions = computed(() => (state.current?.files ?? []).filter((f) => /\.(csv|json)$/i.test(f)))
const scriptOptions = computed(() => (state.current?.files ?? []).filter((f) => /\.m?js$/i.test(f)))
const pageOptions = computed(() => (state.current?.pages ?? []).map((p) => p.path))
const publicUrlPreview = computed(() => (slug.value ? window.location.origin + generateUrl(`/apps/nextwiki/s/${slug.value}`) : t('nextwiki', 'Lowercase letters, digits and dashes')))

async function save() {
	busy.value = true
	error.value = null
	try {
		await api.updateWiki(props.wiki.id, {
			title: title.value,
			homePage: homePage.value,
			publicSlug: slug.value.trim() || null,
			publishDefault: publishDefault.value,
			folderNotes: folderNotes.value,
			propertyFiles: propertyFiles.value,
		})
		await api.updateWiki(props.wiki.id, { publicEnabled: publicEnabled.value })
		await Promise.all([loadWikis(), openWiki(props.wiki.id, true)])
		showSuccess(t('nextwiki', 'Settings saved'))
		emit('close')
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}

async function reviewScript() {
	if (!scriptPath.value) {
		return
	}
	busy.value = true
	error.value = null
	try {
		const info = await api.script(props.wiki.id, scriptPath.value)
		const text = await api.fileText(props.wiki.id, scriptPath.value)
		scriptReview.value = { path: info.path, hash: info.hash, preview: text.length > 4000 ? `${text.slice(0, 4000)}\n…` : text }
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}

async function approveScript() {
	if (!scriptReview.value) {
		return
	}
	busy.value = true
	try {
		await api.approveScript(props.wiki.id, scriptReview.value.path, scriptReview.value.hash)
		showSuccess(t('nextwiki', 'Approved {path}', { path: scriptReview.value.path }))
		scriptReview.value = null
		await openWiki(props.wiki.id, true)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}

async function reindex() {
	busy.value = true
	try {
		const { indexed } = await api.reindex(props.wiki.id)
		reindexResult.value = n('nextwiki', '{count} page read', '{count} pages read', indexed.pages, { count: indexed.pages })
		await openWiki(props.wiki.id, true)
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}

async function remove() {
	busy.value = true
	try {
		await api.deleteWiki(props.wiki.id)
		state.current = null
		await loadWikis()
		emit('close')
		router.push({ name: 'home' })
	} catch (e) {
		error.value = e instanceof Error ? e.message : String(e)
	} finally {
		busy.value = false
	}
}
</script>
