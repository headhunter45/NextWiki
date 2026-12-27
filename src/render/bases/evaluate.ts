/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Evaluates Bases expressions against a note. Covers the documented core:
 * note/file/formula/this properties, comparison and boolean operators, date
 * arithmetic with duration strings, and the common global functions and
 * methods. Anything else raises an "unsupported" error that the view shows
 * in the cell instead of failing.
 */

import { ExprError, parseExpr, type Expr } from './expr.ts'

export interface BaseRow {
	/** Wiki-relative path. */
	path: string
	/** Parsed frontmatter. */
	properties: Record<string, unknown>
	tags: string[]
	/** Resolved paths of outgoing links. */
	links: string[]
	size: number
	/** Milliseconds since epoch. */
	mtime: number
	ctime?: number
}

export class LinkValue {
	constructor(public path: string, public display?: string) {}
	toString(): string {
		return this.display ?? this.path.replace(/^.*\//, '').replace(/\.md$/i, '')
	}
}

export class FileValue {
	constructor(public row: BaseRow) {}
}

export class UnsupportedError extends Error {}

export interface EvalScope {
	row: BaseRow
	thisRow?: BaseRow
	formulas: Record<string, string>
	/** Formula results already computed for this row (and a guard against cycles). */
	formulaCache: Map<string, unknown>
	/** Paths of all rows, so `file(path)` and `link()` can look things up. */
	rowsByPath?: Map<string, BaseRow>
	/** Bound in custom summary formulas. */
	values?: unknown[]
	now?: Date
}

const DURATION_UNITS: Record<string, number> = {
	ms: 1,
	millisecond: 1,
	s: 1000,
	sec: 1000,
	second: 1000,
	m: 60_000,
	min: 60_000,
	minute: 60_000,
	h: 3_600_000,
	hr: 3_600_000,
	hour: 3_600_000,
	d: 86_400_000,
	day: 86_400_000,
	w: 604_800_000,
	week: 604_800_000,
	M: 2_592_000_000,
	month: 2_592_000_000,
	y: 31_536_000_000,
	year: 31_536_000_000,
}

/** Parses "1 week", "3d", "2 hours", "-1 day" into milliseconds, or null. */
export function parseDuration(text: string): number | null {
	const parts = text.trim().match(/^([+-]?\d+(?:\.\d+)?)\s*([A-Za-z]+)$/)
	if (!parts) {
		return null
	}
	const raw = parts[2]
	const unit = raw === 'M' ? 'M' : raw.toLowerCase().replace(/s$/, '')
	const factor = DURATION_UNITS[unit] ?? DURATION_UNITS[raw]
	return factor === undefined ? null : Number(parts[1]) * factor
}

function toDate(value: unknown): Date | null {
	if (value instanceof Date) {
		return value
	}
	if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}([T ][\d:.]+(Z|[+-]\d{2}:?\d{2})?)?$/.test(value.trim())) {
		const text = value.trim()
		// Plain dates are local days, like Obsidian.
		const date = /^\d{4}-\d{2}-\d{2}$/.test(text) ? new Date(`${text}T00:00:00`) : new Date(text.replace(' ', 'T'))
		return Number.isNaN(date.getTime()) ? null : date
	}
	return null
}

export function isEmpty(value: unknown): boolean {
	return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)
}

export function truthy(value: unknown): boolean {
	if (Array.isArray(value)) {
		return value.length > 0
	}
	return Boolean(value) && value !== 'false'
}

export function equals(a: unknown, b: unknown): boolean {
	if (a instanceof LinkValue || b instanceof LinkValue) {
		return linkPath(a) === linkPath(b)
	}
	const da = toDate(a)
	const db = toDate(b)
	if (da && db && (a instanceof Date || b instanceof Date)) {
		return da.getTime() === db.getTime()
	}
	if (Array.isArray(a) && Array.isArray(b)) {
		return a.length === b.length && a.every((v, i) => equals(v, b[i]))
	}
	if (typeof a === 'number' && typeof b === 'string' && b.trim() !== '' && !Number.isNaN(Number(b))) {
		return a === Number(b)
	}
	if (typeof b === 'number' && typeof a === 'string' && a.trim() !== '' && !Number.isNaN(Number(a))) {
		return b === Number(a)
	}
	if ((a === null || a === undefined) && (b === null || b === undefined)) {
		return true
	}
	return a === b
}

function linkPath(value: unknown): string {
	if (value instanceof LinkValue) {
		return value.path.toLowerCase().replace(/\.md$/i, '')
	}
	if (value instanceof FileValue) {
		return value.row.path.toLowerCase().replace(/\.md$/i, '')
	}
	return String(value ?? '').replace(/^\[\[|\]\]$/g, '').toLowerCase().replace(/\.md$/i, '')
}

export function compare(a: unknown, b: unknown): number {
	if (a === null || a === undefined || a === '') {
		return b === null || b === undefined || b === '' ? 0 : 1
	}
	if (b === null || b === undefined || b === '') {
		return -1
	}
	const da = toDate(a)
	const db = toDate(b)
	if (da && db) {
		return da.getTime() - db.getTime()
	}
	if (typeof a === 'number' && typeof b === 'number') {
		return a - b
	}
	if (typeof a === 'boolean' && typeof b === 'boolean') {
		return Number(a) - Number(b)
	}
	const na = Number(a)
	const nb = Number(b)
	if (typeof a !== 'object' && typeof b !== 'object' && !Number.isNaN(na) && !Number.isNaN(nb) && String(a).trim() !== '' && String(b).trim() !== '') {
		return na - nb
	}
	return String(a).localeCompare(String(b), undefined, { numeric: true, sensitivity: 'base' })
}

function fileProperty(row: BaseRow, name: string): unknown {
	const fileName = row.path.replace(/^.*\//, '')
	switch (name) {
	case 'name':
		return fileName
	case 'basename':
		return fileName.replace(/\.[^.]+$/, '')
	case 'path':
		return row.path
	case 'folder':
		return row.path.includes('/') ? row.path.replace(/\/[^/]*$/, '') : ''
	case 'ext':
		return fileName.includes('.') ? fileName.replace(/^.*\./, '') : ''
	case 'size':
		return row.size
	case 'mtime':
		return new Date(row.mtime)
	case 'ctime':
		return new Date(row.ctime ?? row.mtime)
	case 'tags':
		return row.tags.map((t) => `#${t}`)
	case 'links':
		return row.links.map((p) => new LinkValue(p))
	case 'properties':
		return row.properties
	case 'file':
		return new FileValue(row)
	default:
		throw new UnsupportedError(`file.${name} is not supported yet`)
	}
}

function fileMethod(row: BaseRow, name: string, args: unknown[]): unknown {
	switch (name) {
	case 'hasTag': {
		const tags = row.tags.map((t) => t.toLowerCase())
		return args.some((arg) => {
			const wanted = String(arg).replace(/^#/, '').toLowerCase()
			return tags.some((t) => t === wanted || t.startsWith(`${wanted}/`))
		})
	}
	case 'inFolder': {
		const folder = String(args[0] ?? '').replace(/^\/+|\/+$/g, '').toLowerCase()
		return folder === '' || row.path.toLowerCase().startsWith(`${folder}/`)
	}
	case 'hasLink': {
		const wanted = linkPath(args[0])
		return row.links.some((p) => {
			const path = p.toLowerCase().replace(/\.md$/i, '')
			return path === wanted || path.endsWith(`/${wanted}`)
		})
	}
	case 'hasProperty':
		return Object.prototype.hasOwnProperty.call(row.properties, String(args[0]))
	case 'asLink':
		return new LinkValue(row.path, args[0] === undefined ? undefined : String(args[0]))
	default:
		throw new UnsupportedError(`file.${name}() is not supported yet`)
	}
}

function pad(n: number, width = 2): string {
	return String(n).padStart(width, '0')
}

export function formatDate(date: Date, format = 'YYYY-MM-DD'): string {
	const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
	const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
	const tokens: Record<string, string> = {
		YYYY: String(date.getFullYear()),
		YY: String(date.getFullYear()).slice(-2),
		MMMM: months[date.getMonth()],
		MMM: months[date.getMonth()].slice(0, 3),
		MM: pad(date.getMonth() + 1),
		M: String(date.getMonth() + 1),
		DD: pad(date.getDate()),
		D: String(date.getDate()),
		dddd: days[date.getDay()],
		ddd: days[date.getDay()].slice(0, 3),
		HH: pad(date.getHours()),
		H: String(date.getHours()),
		mm: pad(date.getMinutes()),
		ss: pad(date.getSeconds()),
	}
	return format.replace(/YYYY|YY|MMMM|MMM|MM|M|DD|D|dddd|ddd|HH|H|mm|ss/g, (t) => tokens[t] ?? t)
}

function relative(date: Date, now: Date): string {
	const diff = date.getTime() - now.getTime()
	const abs = Math.abs(diff)
	const units: Array<[number, string]> = [[31_536_000_000, 'year'], [2_592_000_000, 'month'], [604_800_000, 'week'], [86_400_000, 'day'], [3_600_000, 'hour'], [60_000, 'minute']]
	for (const [ms, unit] of units) {
		if (abs >= ms) {
			const n = Math.round(abs / ms)
			const label = `${n} ${unit}${n === 1 ? '' : 's'}`
			return diff < 0 ? `${label} ago` : `in ${label}`
		}
	}
	return 'just now'
}

function method(target: unknown, name: string, args: unknown[], scope: EvalScope): unknown {
	if (target instanceof FileValue) {
		return fileMethod(target.row, name, args)
	}
	// Methods every value has.
	switch (name) {
	case 'isEmpty':
		return isEmpty(target)
	case 'isTruthy':
		return truthy(target)
	case 'toString':
		return displayText(target)
	case 'isType': {
		const type = String(args[0])
		return typeOf(target) === type
	}
	}
	const date = target instanceof Date ? target : null
	if (date) {
		switch (name) {
		case 'format':
			return formatDate(date, args[0] === undefined ? undefined : String(args[0]))
		case 'date':
			return new Date(date.getFullYear(), date.getMonth(), date.getDate())
		case 'time':
			return formatDate(date, 'HH:mm:ss')
		case 'relative':
			return relative(date, scope.now ?? new Date())
		}
	}
	if (typeof target === 'string') {
		switch (name) {
		case 'contains':
			return target.toLowerCase().includes(String(args[0]).toLowerCase())
		case 'containsAll':
			return args.every((a) => target.toLowerCase().includes(String(a).toLowerCase()))
		case 'containsAny':
			return args.some((a) => target.toLowerCase().includes(String(a).toLowerCase()))
		case 'startsWith':
			return target.startsWith(String(args[0]))
		case 'endsWith':
			return target.endsWith(String(args[0]))
		case 'lower':
			return target.toLowerCase()
		case 'upper':
			return target.toUpperCase()
		case 'title':
			return target.replace(/\b\p{L}/gu, (c) => c.toUpperCase())
		case 'trim':
			return target.trim()
		case 'replace':
			return target.split(String(args[0])).join(String(args[1] ?? ''))
		case 'split':
			return target.split(String(args[0] ?? ','))
		case 'slice':
			return target.slice(Number(args[0] ?? 0), args[1] === undefined ? undefined : Number(args[1]))
		case 'reverse':
			return [...target].reverse().join('')
		case 'repeat':
			return target.repeat(Math.max(0, Math.min(1000, Number(args[0] ?? 0))))
		}
	}
	if (typeof target === 'number') {
		switch (name) {
		case 'round': {
			const digits = Number(args[0] ?? 0)
			const f = 10 ** digits
			return Math.round(target * f) / f
		}
		case 'floor':
			return Math.floor(target)
		case 'ceil':
			return Math.ceil(target)
		case 'abs':
			return Math.abs(target)
		case 'toFixed':
			return target.toFixed(Number(args[0] ?? 0))
		}
	}
	if (Array.isArray(target)) {
		switch (name) {
		case 'contains':
			return target.some((v) => equals(v, args[0]) || (typeof v === 'string' && typeof args[0] === 'string' && v.replace(/^#/, '').toLowerCase() === args[0].replace(/^#/, '').toLowerCase()))
		case 'containsAll':
			return args.every((a) => target.some((v) => equals(v, a)))
		case 'containsAny':
			return args.some((a) => target.some((v) => equals(v, a)))
		case 'join':
			return target.map(displayText).join(args[0] === undefined ? ', ' : String(args[0]))
		case 'reverse':
			return [...target].reverse()
		case 'sort':
			return [...target].sort(compare)
		case 'unique':
			return target.filter((v, i) => target.findIndex((w) => equals(v, w)) === i)
		case 'slice':
			return target.slice(Number(args[0] ?? 0), args[1] === undefined ? undefined : Number(args[1]))
		case 'flat':
			return target.flat()
		}
	}
	if (target instanceof LinkValue && name === 'asFile') {
		const row = scope.rowsByPath?.get(target.path)
		return row ? new FileValue(row) : null
	}
	throw new UnsupportedError(`.${name}() is not supported yet`)
}

function typeOf(value: unknown): string {
	if (value === null || value === undefined) {
		return 'null'
	}
	if (Array.isArray(value)) {
		return 'list'
	}
	if (value instanceof Date) {
		return 'date'
	}
	if (value instanceof LinkValue) {
		return 'link'
	}
	if (value instanceof FileValue) {
		return 'file'
	}
	return typeof value === 'object' ? 'object' : typeof value
}

function property(target: unknown, name: string, scope: EvalScope): unknown {
	if (target instanceof FileValue) {
		return fileProperty(target.row, name)
	}
	if (target instanceof Date) {
		const map: Record<string, number> = {
			year: target.getFullYear(),
			month: target.getMonth() + 1,
			day: target.getDate(),
			hour: target.getHours(),
			minute: target.getMinutes(),
			second: target.getSeconds(),
		}
		if (name in map) {
			return map[name]
		}
	}
	if (name === 'length' && (typeof target === 'string' || Array.isArray(target))) {
		return target.length
	}
	if (target instanceof LinkValue) {
		if (name === 'path') {
			return target.path
		}
		const row = scope.rowsByPath?.get(target.path)
		return row ? row.properties[name] ?? null : null
	}
	if (target && typeof target === 'object' && !Array.isArray(target)) {
		return (target as Record<string, unknown>)[name] ?? null
	}
	return null
}

/** Special objects for `note`, `file`, `formula` and `this`. */
class Namespace {
	constructor(public kind: 'note' | 'formula' | 'this') {}
}

function globalCall(name: string, args: unknown[], scope: EvalScope): unknown {
	switch (name) {
	case 'if':
		return truthy(args[0]) ? args[1] : (args[2] ?? null)
	case 'now':
		return scope.now ?? new Date()
	case 'today': {
		const now = scope.now ?? new Date()
		return new Date(now.getFullYear(), now.getMonth(), now.getDate())
	}
	case 'date':
		return toDate(args[0]) ?? null
	case 'number': {
		const v = args[0]
		if (v instanceof Date) {
			return v.getTime()
		}
		if (typeof v === 'boolean') {
			return v ? 1 : 0
		}
		const n = Number(v)
		return Number.isNaN(n) ? null : n
	}
	case 'string':
		return displayText(args[0])
	case 'list':
		return Array.isArray(args[0]) ? args[0] : (args[0] === null || args[0] === undefined ? [] : [args[0]])
	case 'link': {
		const target = args[0] instanceof FileValue ? args[0].row.path : String(args[0] ?? '')
		return new LinkValue(target, args[1] === undefined ? undefined : displayText(args[1]))
	}
	case 'file': {
		const path = args[0] instanceof LinkValue ? args[0].path : String(args[0] ?? '')
		const row = scope.rowsByPath?.get(path) ?? scope.rowsByPath?.get(`${path}.md`)
		return row ? new FileValue(row) : null
	}
	case 'max':
		return args.flat().reduce((a, b) => (a === undefined || compare(b, a) > 0 ? b : a), undefined) ?? null
	case 'min':
		return args.flat().reduce((a, b) => (a === undefined || compare(b, a) < 0 ? b : a), undefined) ?? null
	case 'icon':
	case 'image':
		return displayText(args[0])
	case 'escapeHTML':
		return displayText(args[0]).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
	default:
		throw new UnsupportedError(`${name}() is not supported yet`)
	}
}

function arithmetic(op: string, a: unknown, b: unknown): unknown {
	const da = a instanceof Date ? a : null
	const db = b instanceof Date ? b : toDate(b)
	if (da && (op === '+' || op === '-')) {
		if (typeof b === 'string') {
			const ms = parseDuration(b)
			if (ms !== null) {
				return new Date(da.getTime() + (op === '+' ? ms : -ms))
			}
		}
		if (typeof b === 'number') {
			return new Date(da.getTime() + (op === '+' ? b : -b))
		}
		if (db && op === '-') {
			return da.getTime() - db.getTime()
		}
	}
	if (op === '+' && (typeof a === 'string' || typeof b === 'string')) {
		const date = toDate(a)
		const ms = typeof b === 'string' ? parseDuration(b) : null
		if (date && ms !== null) {
			return new Date(date.getTime() + ms)
		}
		return displayText(a) + displayText(b)
	}
	if (op === '+' && Array.isArray(a)) {
		return [...a, ...(Array.isArray(b) ? b : [b])]
	}
	const na = Number(a instanceof Date ? a.getTime() : a)
	const nb = Number(b instanceof Date ? b.getTime() : b)
	switch (op) {
	case '+': return na + nb
	case '-': return na - nb
	case '*': return na * nb
	case '/': return nb === 0 ? null : na / nb
	case '%': return nb === 0 ? null : na % nb
	}
	return null
}

function evalNode(expr: Expr, scope: EvalScope): unknown {
	switch (expr.kind) {
	case 'literal':
		return expr.value
	case 'array':
		return expr.items.map((item) => evalNode(item, scope))
	case 'ident':
		switch (expr.name) {
		case 'note':
			return new Namespace('note')
		case 'formula':
			return new Namespace('formula')
		case 'this':
			return new Namespace('this')
		case 'file':
			return new FileValue(scope.row)
		case 'values':
			if (scope.values) {
				return scope.values
			}
		}
		return scope.row.properties[expr.name] ?? null
	case 'member': {
		const object = evalNode(expr.object, scope)
		if (object instanceof Namespace) {
			if (object.kind === 'note') {
				return scope.row.properties[expr.name] ?? null
			}
			if (object.kind === 'formula') {
				return evaluateFormula(expr.name, scope)
			}
			// `this`: the note that embeds the base.
			if (!scope.thisRow) {
				return null
			}
			if (expr.name === 'file') {
				return new FileValue(scope.thisRow)
			}
			return scope.thisRow.properties[expr.name] ?? null
		}
		return property(object, expr.name, scope)
	}
	case 'index': {
		const object = evalNode(expr.object, scope)
		const index = evalNode(expr.index, scope)
		if (object instanceof Namespace) {
			return evalNode({ kind: 'member', object: expr.object, name: String(index) }, scope)
		}
		if (Array.isArray(object)) {
			const i = Number(index)
			return object[i < 0 ? object.length + i : i] ?? null
		}
		return property(object, String(index), scope)
	}
	case 'call': {
		const args = expr.args.map((arg) => evalNode(arg, scope))
		if (expr.callee.kind === 'ident') {
			return globalCall(expr.callee.name, args, scope)
		}
		if (expr.callee.kind === 'member') {
			const target = evalNode(expr.callee.object, scope)
			return method(target, expr.callee.name, args, scope)
		}
		throw new ExprError('That expression cannot be called')
	}
	case 'unary': {
		const value = evalNode(expr.operand, scope)
		return expr.op === '!' ? !truthy(value) : -Number(value)
	}
	case 'binary': {
		if (expr.op === '&&') {
			return truthy(evalNode(expr.left, scope)) && truthy(evalNode(expr.right, scope))
		}
		if (expr.op === '||') {
			const left = evalNode(expr.left, scope)
			return truthy(left) ? left : evalNode(expr.right, scope)
		}
		const left = evalNode(expr.left, scope)
		const right = evalNode(expr.right, scope)
		switch (expr.op) {
		case '==': return equals(left, right)
		case '!=': return !equals(left, right)
		case '<': return compare(left, right) < 0 && !isEmpty(left) && !isEmpty(right)
		case '>': return compare(left, right) > 0 && !isEmpty(left) && !isEmpty(right)
		case '<=': return compare(left, right) <= 0 && !isEmpty(left) && !isEmpty(right)
		case '>=': return compare(left, right) >= 0 && !isEmpty(left) && !isEmpty(right)
		default: return arithmetic(expr.op, left, right)
		}
	}
	}
}

const CYCLE = Symbol('cycle')

export function evaluateFormula(name: string, scope: EvalScope): unknown {
	if (scope.formulaCache.has(name)) {
		const cached = scope.formulaCache.get(name)
		if (cached === CYCLE) {
			throw new ExprError(`Formula "${name}" refers to itself`)
		}
		return cached
	}
	const source = scope.formulas[name]
	if (source === undefined) {
		return null
	}
	scope.formulaCache.set(name, CYCLE)
	try {
		const value = evalNode(parseExpr(String(source)), scope)
		scope.formulaCache.set(name, value)
		return value
	} catch (e) {
		scope.formulaCache.delete(name)
		throw e
	}
}

export function evaluate(source: string, scope: EvalScope): unknown {
	return evalNode(parseExpr(source), scope)
}

/** Plain text for a value, as shown in a cell or joined into a string. */
export function displayText(value: unknown): string {
	if (value === null || value === undefined) {
		return ''
	}
	if (value instanceof Date) {
		const hasTime = value.getHours() !== 0 || value.getMinutes() !== 0 || value.getSeconds() !== 0
		return formatDate(value, hasTime ? 'YYYY-MM-DD HH:mm' : 'YYYY-MM-DD')
	}
	if (Array.isArray(value)) {
		return value.map(displayText).join(', ')
	}
	if (value instanceof LinkValue) {
		return value.toString()
	}
	if (value instanceof FileValue) {
		return value.row.path.replace(/^.*\//, '').replace(/\.md$/i, '')
	}
	if (typeof value === 'number') {
		return Number.isInteger(value) ? String(value) : String(Math.round(value * 1000) / 1000)
	}
	if (typeof value === 'object') {
		return JSON.stringify(value)
	}
	return String(value)
}
