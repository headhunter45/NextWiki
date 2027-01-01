/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Computes a Bases view: which notes match, the columns, sorting, grouping
 * and summaries. Rendering is left to the caller (the web UI's BaseView).
 * The `.base` format: https://obsidian.md/help/bases/syntax
 */

import { parse as parseYaml } from 'yaml'
import { LinkResolver } from '../resolve.ts'
import {
	type BaseRow,
	type EvalScope,
	LinkValue,
	UnsupportedError,
	compare,
	displayText,
	equals,
	evaluate,
	isEmpty,
	truthy,
} from './evaluate.ts'

export type FilterSpec = string | { and?: FilterSpec[], or?: FilterSpec[], not?: FilterSpec[] }

export interface ViewSpec {
	type?: string
	name?: string
	limit?: number
	filters?: FilterSpec
	order?: string[]
	sort?: Array<{ property: string, direction?: string }>
	groupBy?: { property: string, direction?: string }
	summaries?: Record<string, string>
	/** Cards view: the property that holds each card's image. */
	image?: string
	/** List view: bullets (the default), numbers or no markers. */
	markers?: 'bullet' | 'number' | 'none'
	/** List view: what goes between properties on one line (default " · "). */
	separator?: string
	/** List view: show each property on its own line under the item. */
	indentProperties?: boolean
}

export interface BaseSpec {
	/** A CSV or JSON data file to list instead of notes (NextWiki extension). */
	source?: string
	filters?: FilterSpec
	formulas?: Record<string, string>
	properties?: Record<string, { displayName?: string }>
	summaries?: Record<string, string>
	views?: ViewSpec[]
}

export interface Cell {
	value: unknown
	text: string
	/** Set when the value is a link to a note. */
	link?: string
	error?: string
}

export interface Column {
	id: string
	label: string
}

export interface ResultRow {
	path: string
	cells: Record<string, Cell>
}

export interface ResultGroup {
	key: Cell | null
	rows: ResultRow[]
}

export interface BaseResult {
	view: ViewSpec
	views: string[]
	viewType: string
	/** False for view types this app can't draw yet (shown as a table). */
	supportedType: boolean
	columns: Column[]
	groups: ResultGroup[]
	summaries: Record<string, Cell>
	total: number
	errors: string[]
}

export const SUPPORTED_VIEW_TYPES = ['table', 'cards', 'list']

export function parseBase(source: string): BaseSpec {
	const parsed = parseYaml(source)
	if (parsed === null || parsed === undefined) {
		return {}
	}
	if (typeof parsed !== 'object' || Array.isArray(parsed)) {
		throw new Error('A base must be a YAML mapping')
	}
	return parsed as BaseSpec
}

/** `status` and `note.status` are the same property. */
export function normalizeProperty(id: string): string {
	if (id.startsWith('note.') || id.startsWith('file.') || id.startsWith('formula.')) {
		return id
	}
	return `note.${id}`
}

function defaultLabel(id: string): string {
	const [scope, ...rest] = id.split('.')
	const name = rest.join('.')
	if (scope === 'file') {
		return { name: 'File name', basename: 'Name', path: 'Path', folder: 'Folder', ext: 'Extension', size: 'Size', mtime: 'Modified', ctime: 'Created', tags: 'Tags', links: 'Links' }[name] ?? name
	}
	return name
}

const LINK_STRING = /^\[\[([^\]]+)\]\]$/

/**
 * Obsidian stores link properties as "[[Note]]" strings; turn them into links.
 */
function normalizeValue(value: unknown, resolver: LinkResolver, fromPath: string): unknown {
	if (typeof value === 'string') {
		const match = value.match(LINK_STRING)
		if (match) {
			const [target, alias] = match[1].split('|')
			const file = target.split('#')[0]
			return new LinkValue(resolver.resolve(file, fromPath) ?? file, alias)
		}
		return value
	}
	if (Array.isArray(value)) {
		return value.map((v) => normalizeValue(v, resolver, fromPath))
	}
	return value
}

function matches(filter: FilterSpec | undefined, scope: EvalScope, errors: Set<string>): boolean {
	if (filter === undefined || filter === null) {
		return true
	}
	if (typeof filter === 'string') {
		try {
			return truthy(evaluate(filter, scope))
		} catch (e) {
			errors.add(`Filter "${filter}": ${e instanceof Error ? e.message : String(e)}`)
			return false
		}
	}
	if (filter.and) {
		return filter.and.every((f) => matches(f, scope, errors))
	}
	if (filter.or) {
		return filter.or.some((f) => matches(f, scope, errors))
	}
	if (filter.not) {
		return !filter.not.some((f) => matches(f, scope, errors))
	}
	return true
}

function valueOf(id: string, scope: EvalScope): unknown {
	return evaluate(id.replace(/^note\.(.+)$/, (_, name: string) => /^[\p{L}_$][\p{L}\p{N}_$]*$/u.test(name) ? `note.${name}` : `note[${JSON.stringify(name)}]`), scope)
}

function toCell(value: unknown): Cell {
	const cell: Cell = { value, text: displayText(value) }
	if (value instanceof LinkValue) {
		cell.link = value.path
	}
	return cell
}

function errorCell(e: unknown): Cell {
	const message = e instanceof Error ? e.message : String(e)
	return { value: null, text: '', error: e instanceof UnsupportedError ? message : `Error: ${message}` }
}

const BUILTIN_SUMMARIES: Record<string, (values: unknown[]) => unknown> = {
	average: (values) => {
		const nums = values.map(Number).filter((n) => !Number.isNaN(n) && n !== null)
		return nums.length ? nums.reduce((a, b) => a + b, 0) / nums.length : null
	},
	min: (values) => values.filter((v) => !isEmpty(v)).reduce((a, b) => (a === undefined || compare(b, a) < 0 ? b : a), undefined) ?? null,
	max: (values) => values.filter((v) => !isEmpty(v)).reduce((a, b) => (a === undefined || compare(b, a) > 0 ? b : a), undefined) ?? null,
	sum: (values) => values.map(Number).filter((n) => !Number.isNaN(n)).reduce((a, b) => a + b, 0),
	median: (values) => {
		const nums = values.map(Number).filter((n) => !Number.isNaN(n)).sort((a, b) => a - b)
		if (!nums.length) {
			return null
		}
		const mid = Math.floor(nums.length / 2)
		return nums.length % 2 ? nums[mid] : (nums[mid - 1] + nums[mid]) / 2
	},
	earliest: (values) => BUILTIN_SUMMARIES.min(values),
	latest: (values) => BUILTIN_SUMMARIES.max(values),
	checked: (values) => values.filter((v) => v === true).length,
	unchecked: (values) => values.filter((v) => v === false).length,
	empty: (values) => values.filter(isEmpty).length,
	filled: (values) => values.filter((v) => !isEmpty(v)).length,
	unique: (values) => values.filter((v, i) => values.findIndex((w) => equals(v, w)) === i).length,
}

export interface EvaluateOptions {
	/** View name to show; the first view by default. */
	view?: string
	/** The note that embeds the base, for `this`. */
	thisPath?: string
	now?: Date
	/** Columns to show when the view lists none (data files: their fields). */
	defaultOrder?: string[]
}

export function evaluateBase(spec: BaseSpec, inputRows: BaseRow[], options: EvaluateOptions = {}): BaseResult {
	const errors = new Set<string>()
	const views = Array.isArray(spec.views) && spec.views.length ? spec.views : [{ type: 'table', name: 'Table' }]
	const view = (options.view ? views.find((v) => v.name === options.view) : undefined) ?? views[0]
	const viewType = view.type ?? 'table'
	const formulas: Record<string, string> = {}
	for (const [name, source] of Object.entries(spec.formulas ?? {})) {
		formulas[name] = String(source)
	}

	const resolver = new LinkResolver(inputRows.map((r) => r.path))
	const rows = inputRows.map((row) => {
		const properties: Record<string, unknown> = {}
		for (const [key, value] of Object.entries(row.properties ?? {})) {
			properties[key] = normalizeValue(value, resolver, row.path)
		}
		return { ...row, properties }
	})
	const rowsByPath = new Map(rows.map((r) => [r.path, r]))
	const thisRow = options.thisPath ? rowsByPath.get(options.thisPath) : undefined
	const scopeFor = (row: BaseRow): EvalScope => ({ row, thisRow, formulas, formulaCache: new Map(), rowsByPath, now: options.now })

	// Filter.
	let selected = rows
		.map((row) => ({ row, scope: scopeFor(row) }))
		.filter(({ scope }) => matches(spec.filters, scope, errors) && matches(view.filters, scope, errors))

	// Columns.
	const order = (Array.isArray(view.order) && view.order.length ? view.order : (options.defaultOrder?.length ? options.defaultOrder : ['file.name'])).map(String)
	const columns: Column[] = order.map((raw) => {
		const id = normalizeProperty(raw)
		const configured = spec.properties?.[raw]?.displayName ?? spec.properties?.[id]?.displayName
		return { id, label: configured ?? defaultLabel(id) }
	})

	// Sort.
	const sorts = (Array.isArray(view.sort) ? view.sort : []).map((s) => ({ id: normalizeProperty(String(s.property)), desc: String(s.direction ?? 'ASC').toUpperCase() === 'DESC' }))
	const sortValue = (scope: EvalScope, id: string): unknown => {
		try {
			return valueOf(id, scope)
		} catch {
			return null
		}
	}
	selected.sort((a, b) => {
		for (const s of sorts) {
			const c = compare(sortValue(a.scope, s.id), sortValue(b.scope, s.id))
			if (c !== 0) {
				return s.desc ? -c : c
			}
		}
		return a.row.path.localeCompare(b.row.path, undefined, { numeric: true, sensitivity: 'base' })
	})

	const total = selected.length
	if (typeof view.limit === 'number' && view.limit > 0) {
		selected = selected.slice(0, view.limit)
	}

	const toResultRow = ({ row, scope }: { row: BaseRow, scope: EvalScope }): ResultRow => {
		const cells: Record<string, Cell> = {}
		for (const column of columns) {
			try {
				cells[column.id] = toCell(valueOf(column.id, scope))
			} catch (e) {
				cells[column.id] = errorCell(e)
				errors.add(`${column.label}: ${e instanceof Error ? e.message : String(e)}`)
			}
		}
		return { path: row.path, cells }
	}

	// Group.
	let groups: ResultGroup[]
	if (view.groupBy?.property) {
		const id = normalizeProperty(String(view.groupBy.property))
		const desc = String(view.groupBy.direction ?? 'ASC').toUpperCase() === 'DESC'
		const buckets: Array<{ key: unknown, items: typeof selected }> = []
		for (const item of selected) {
			const key = sortValue(item.scope, id)
			const bucket = buckets.find((b) => equals(b.key, key) || (displayText(b.key) === displayText(key)))
			if (bucket) {
				bucket.items.push(item)
			} else {
				buckets.push({ key, items: [item] })
			}
		}
		buckets.sort((a, b) => (desc ? -1 : 1) * compare(a.key, b.key))
		groups = buckets.map((b) => ({ key: toCell(b.key), rows: b.items.map(toResultRow) }))
	} else {
		groups = [{ key: null, rows: selected.map(toResultRow) }]
	}

	// Summaries.
	const summaries: Record<string, Cell> = {}
	for (const [raw, summaryName] of Object.entries(view.summaries ?? {})) {
		const id = normalizeProperty(raw)
		const values = selected.map(({ scope }) => sortValue(scope, id))
		const builtin = BUILTIN_SUMMARIES[String(summaryName).toLowerCase()]
		try {
			if (builtin) {
				summaries[id] = toCell(builtin(values))
			} else if (spec.summaries?.[String(summaryName)]) {
				const scope: EvalScope = { row: { path: '', properties: {}, tags: [], links: [], size: 0, mtime: 0 }, formulas, formulaCache: new Map(), rowsByPath, values, now: options.now }
				summaries[id] = toCell(evaluate(String(spec.summaries[String(summaryName)]), scope))
			} else {
				summaries[id] = { value: null, text: '', error: `Unknown summary "${summaryName}"` }
			}
		} catch (e) {
			summaries[id] = errorCell(e)
		}
	}

	return {
		view,
		views: views.map((v, i) => v.name ?? `View ${i + 1}`),
		viewType,
		supportedType: SUPPORTED_VIEW_TYPES.includes(viewType),
		columns,
		groups,
		summaries,
		total,
		errors: [...errors],
	}
}

export type { BaseRow } from './evaluate.ts'
export * from './data.ts'
