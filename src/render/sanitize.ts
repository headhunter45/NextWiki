/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { defaultSchema, type Options } from 'rehype-sanitize'

/**
 * GitHub's sanitize schema plus what Obsidian notes need: callouts,
 * highlights, collapsible sections, audio and video, and the data attributes
 * the web UI uses to upgrade Bases and embeds. Scripts, event handlers,
 * iframes, forms and styles stay out. Element ids get a `user-content-`
 * prefix so notes can't clobber the page's own elements.
 */
const dataAttributes = [
	'dataCallout',
	'dataCalloutFold',
	'dataBaseSource',
	'dataBasePath',
	'dataBaseView',
	'dataEmbedPath',
	'dataDirective',
	'dataHref',
	'dataTag',
	'dataPlugin',
	'dataPath',
	'dataLineStart',
	'dataLineEnd',
	'dataSource',
]

/**
 * The default schema limits `class` to a few values on some elements (task
 * lists, footnotes, code languages); drop those limits so callouts, tags and
 * links keep their classes.
 */
function withoutClassLimits(attributes: NonNullable<Options['attributes']>): NonNullable<Options['attributes']> {
	const out: NonNullable<Options['attributes']> = {}
	for (const [tag, list] of Object.entries(attributes)) {
		out[tag] = (list ?? []).filter((entry) => !(Array.isArray(entry) && entry[0] === 'className'))
	}
	return out
}

const baseAttributes = withoutClassLimits(defaultSchema.attributes ?? {})

export const sanitizeSchema: Options = {
	...defaultSchema,
	tagNames: [...(defaultSchema.tagNames ?? []), 'mark', 'details', 'summary', 'audio', 'video', 'source', 'section', 'figure', 'figcaption'],
	attributes: {
		...baseAttributes,
		'*': [...(baseAttributes['*'] ?? []), 'className', ...dataAttributes],
		a: [...(baseAttributes.a ?? []), 'className', ...dataAttributes],
		img: [...(baseAttributes.img ?? []), 'width', 'height', 'loading'],
		audio: ['src', 'controls'],
		video: ['src', 'controls', 'width', 'height'],
		source: ['src', 'type'],
		details: ['open'],
		code: [...(baseAttributes.code ?? []), 'className'],
		input: [...(baseAttributes.input ?? []), 'className'],
	},
	protocols: {
		...defaultSchema.protocols,
		src: ['http', 'https'],
	},
}
