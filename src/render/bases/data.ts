/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * CSV and JSON data files as Bases rows. A base with `source: data/items.csv`
 * (or `source: data/game.json#items`) lists the file's records instead of
 * notes, and a data file with a `file` column can add properties to the
 * files it names (property files, set in the wiki settings).
 */

import type { BaseRow } from './evaluate.ts'

export type DataRecord = Record<string, unknown>

/** Largest data file the browser will parse. */
export const MAX_DATA_BYTES = 5 * 1024 * 1024

export interface DataSource {
	/** Path of the data file as written in the base. */
	file: string
	/** Dotted path to the array inside a JSON file, or empty. */
	pointer: string
}

export function parseSource(source: unknown): DataSource | null {
	if (typeof source !== 'string' || source.trim() === '') {
		return null
	}
	const [file, pointer = ''] = source.trim().split('#', 2)
	if (!/\.(csv|json)$/i.test(file)) {
		return null
	}
	return { file, pointer }
}

export function isDataFile(path: string): boolean {
	return /\.(csv|json)$/i.test(path)
}

/**
 * Parses a data file into records. CSV needs a header row; values that look
 * like numbers or true/false become numbers and booleans. JSON must hold an
 * array of objects, or an object whose `pointer` path leads to one.
 */
export function parseDataFile(path: string, text: string, pointer = ''): DataRecord[] {
	if (text.length > MAX_DATA_BYTES) {
		throw new Error(`${path} is larger than 5 MB`)
	}
	if (/\.csv$/i.test(path)) {
		return csvRecords(text)
	}
	let value: unknown = JSON.parse(text)
	for (const key of pointer.split('.').filter((k) => k !== '')) {
		if (value === null || typeof value !== 'object') {
			throw new Error(`${path} has nothing at "${pointer}"`)
		}
		value = (value as Record<string, unknown>)[key]
	}
	if (!Array.isArray(value)) {
		throw new Error(`${path}${pointer ? `#${pointer}` : ''} is not a list`)
	}
	return value.map((item) => (item !== null && typeof item === 'object' && !Array.isArray(item) ? item as DataRecord : { value: item }))
}

/** Rows for evaluateBase: one per record, addressed as `file#n`. */
export function recordsToRows(file: string, records: DataRecord[]): BaseRow[] {
	return records.map((properties, i) => ({
		path: `${file}#${i + 1}`,
		properties,
		tags: [],
		links: [],
		size: 0,
		mtime: 0,
	}))
}

/** Column names in first-seen order, for a base that lists none. */
export function recordColumns(records: DataRecord[]): string[] {
	const seen = new Set<string>()
	for (const record of records) {
		for (const key of Object.keys(record)) {
			seen.add(key)
		}
	}
	return [...seen]
}

/**
 * Properties for other files from a property file: each record with a
 * `file` (or `path`) value describes that file; the other columns are its
 * properties. Paths are relative to the wiki root.
 */
export function propertiesByFile(records: DataRecord[]): Map<string, DataRecord> {
	const out = new Map<string, DataRecord>()
	for (const record of records) {
		const target = record.file ?? record.path
		if (typeof target !== 'string' || target.trim() === '') {
			continue
		}
		const { file: _file, path: _path, ...rest } = record
		const key = target.trim().replace(/^\/+/, '')
		out.set(key, { ...(out.get(key) ?? {}), ...rest })
	}
	return out
}

function csvRecords(text: string): DataRecord[] {
	const rows = csvRows(text.replace(/^\uFEFF/, ''))
	if (rows.length === 0) {
		return []
	}
	const header = rows[0].map((h) => h.trim())
	return rows.slice(1)
		.filter((row) => row.some((cell) => cell !== ''))
		.map((row) => {
			const record: DataRecord = {}
			header.forEach((name, i) => {
				if (name !== '') {
					record[name] = typed(row[i] ?? '')
				}
			})
			return record
		})
}

/** RFC 4180 rows: quoted fields, doubled quotes, newlines inside quotes. */
export function csvRows(text: string): string[][] {
	const delimiter = detectDelimiter(text)
	const rows: string[][] = []
	let row: string[] = []
	let field = ''
	let quoted = false
	for (let i = 0; i < text.length; i++) {
		const ch = text[i]
		if (quoted) {
			if (ch === '"') {
				if (text[i + 1] === '"') {
					field += '"'
					i++
				} else {
					quoted = false
				}
			} else {
				field += ch
			}
		} else if (ch === '"' && field === '') {
			quoted = true
		} else if (ch === delimiter) {
			row.push(field)
			field = ''
		} else if (ch === '\n' || ch === '\r') {
			if (ch === '\r' && text[i + 1] === '\n') {
				i++
			}
			row.push(field)
			rows.push(row)
			row = []
			field = ''
		} else {
			field += ch
		}
	}
	if (field !== '' || row.length > 0) {
		row.push(field)
		rows.push(row)
	}
	return rows
}

function detectDelimiter(text: string): string {
	const firstLine = text.slice(0, text.indexOf('\n') === -1 ? undefined : text.indexOf('\n'))
	const counts: Array<[string, number]> = [',', ';', '\t'].map((d) => [d, firstLine.split(d).length - 1])
	counts.sort((a, b) => b[1] - a[1])
	return counts[0][1] > 0 ? counts[0][0] : ','
}

function typed(raw: string): unknown {
	const value = raw.trim()
	if (value === '') {
		return null
	}
	if (/^(true|false)$/i.test(value)) {
		return value.toLowerCase() === 'true'
	}
	if (/^-?(\d+\.?\d*|\.\d+)([eE][-+]?\d+)?$/.test(value) && !/^-?0\d/.test(value)) {
		return Number(value)
	}
	return raw
}
