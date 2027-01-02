<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nw-plugin-status">
		<p v-if="listFailed" class="nw-muted">
			{{ t('nextwiki', 'Could not ask the server which plugins are installed. The browser console says why.') }}
		</p>
		<p v-else-if="!plugins.length" class="nw-muted">
			{{ t('nextwiki', 'No plugins are installed. The server admin installs them with occ nextwiki:plugin:install.') }}
		</p>
		<ul v-else class="nw-plugin-list">
			<li v-for="plugin in plugins" :key="plugin.id">
				<strong>{{ plugin.name }}</strong> <span class="nw-muted">{{ plugin.version }}</span>
				<span v-if="plugin.kind === 'obsidian'" class="nw-muted">{{ t('nextwiki', '(Obsidian plugin)') }}</span>:
				{{ pluginStatus(plugin) }}
				<details v-if="tabFor(plugin.id)" class="nw-obsidian-tab" @toggle="onToggle($event, plugin.id)">
					<summary>{{ t('nextwiki', 'Settings') }}</summary>
					<p class="nw-muted">
						{{ t('nextwiki', 'These settings are kept in this browser only.') }}
					</p>
					<div :ref="(el) => setHost(plugin.id, el as HTMLElement | null)" />
				</details>
			</li>
		</ul>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { onBeforeUnmount } from 'vue'
import { settingTabs } from '../obsidian/registry.ts'
import { type PluginLoadReport, pluginListFailed, pluginLoadReport } from '../pluginLoader.ts'

const plugins = pluginLoadReport()
const hosts = new Map<string, HTMLElement>()
const cleanups = new Map<string, () => void>()

function tabFor(id: string) {
	return settingTabs.find((tab) => tab.pluginId === id)
}

function setHost(id: string, el: HTMLElement | null) {
	if (el) {
		hosts.set(id, el)
	}
}

/** Draws an Obsidian plugin's settings tab when it is opened, and tears it down when closed. */
function onToggle(event: Event, id: string) {
	const open = (event.target as HTMLDetailsElement).open
	cleanups.get(id)?.()
	cleanups.delete(id)
	const host = hosts.get(id)
	const tab = tabFor(id)
	if (open && host && tab) {
		try {
			cleanups.set(id, tab.show(host))
		} catch (e) {
			host.textContent = String(e)
		}
	}
}

onBeforeUnmount(() => {
	for (const cleanup of cleanups.values()) {
		cleanup()
	}
})
const listFailed = pluginListFailed()

function pluginStatus(plugin: PluginLoadReport): string {
	if (plugin.state === 'failed') {
		return t('nextwiki', 'the browser refused to load it. The browser console says why.')
	}
	if (plugin.state === 'slow') {
		return t('nextwiki', 'still loading, or it took too long.')
	}
	return plugin.registered
		? t('nextwiki', 'running.')
		: t('nextwiki', 'loaded, but it did not register with the wiki. The browser console may show an error from it.')
}
</script>
