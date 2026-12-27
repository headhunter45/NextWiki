/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showInfo } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { type PluginHelpers, parseProtocolUrl, protocolHandler } from './plugins.ts'

/**
 * Runs an `obsidian://name?...` link through the plugin that handles `name`,
 * as Obsidian does for plugins that register a protocol handler. Links no
 * plugin handles do nothing, apart from a short message.
 */
export async function runProtocolLink(href: string, helpers?: PluginHelpers): Promise<void> {
	const parsed = parseProtocolUrl(href)
	const handler = parsed ? protocolHandler(parsed.name) : undefined
	if (!parsed || !handler) {
		showInfo(t('nextwiki', 'This link is for an Obsidian feature the wiki doesn\'t have.'))
		return
	}
	if (!helpers) {
		showInfo(t('nextwiki', 'This action isn\'t available here.'))
		return
	}
	try {
		await handler(parsed.params, helpers)
	} catch (e) {
		showError(e instanceof Error ? e.message : String(e))
	}
}
