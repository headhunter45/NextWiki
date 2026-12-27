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
				<strong>{{ plugin.name }}</strong> <span class="nw-muted">{{ plugin.version }}</span>:
				{{ pluginStatus(plugin) }}
			</li>
		</ul>
	</div>
</template>

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { type PluginLoadReport, pluginListFailed, pluginLoadReport } from '../pluginLoader.ts'

const plugins = pluginLoadReport()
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
