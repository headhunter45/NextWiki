/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { evaluateBase, parseBase, type BaseRow } from '../../src/render/bases/engine.ts'
import { evaluate, parseDuration, type EvalScope } from '../../src/render/bases/evaluate.ts'
import { parseExpr } from '../../src/render/bases/expr.ts'

const now = new Date('2026-12-27T12:00:00')

const rows: BaseRow[] = [
	{ path: 'Projects/Alpha.md', properties: { status: 'active', priority: 2, due: '2026-12-30', owner: '[[People/Tom]]', done: false }, tags: ['project', 'project/web'], links: ['People/Tom.md'], size: 100, mtime: now.getTime() - 3_600_000 },
	{ path: 'Projects/Beta.md', properties: { status: 'done', priority: 1, due: '2026-11-01', done: true }, tags: ['project'], links: [], size: 200, mtime: now.getTime() - 86_400_000 * 10 },
	{ path: 'Projects/Gamma.md', properties: { status: 'active', priority: 3, 'due-date': '2027-02-01' }, tags: ['project/mobile'], links: ['Projects/Alpha.md'], size: 50, mtime: now.getTime() },
	{ path: 'People/Tom.md', properties: { role: 'engineer' }, tags: ['person'], links: [], size: 10, mtime: now.getTime() },
]

function scope(row: BaseRow, extra: Partial<EvalScope> = {}): EvalScope {
	return { row, formulas: {}, formulaCache: new Map(), rowsByPath: new Map(rows.map((r) => [r.path, r])), now, ...extra }
}

describe('expressions', () => {
	it('parses with precedence', () => {
		expect(parseExpr('1 + 2 * 3')).toEqual({
			kind: 'binary', op: '+', left: { kind: 'literal', value: 1 },
			right: { kind: 'binary', op: '*', left: { kind: 'literal', value: 2 }, right: { kind: 'literal', value: 3 } },
		})
		expect(evaluate('1 + 2 * 3 == 7 && !(2 > 3)', scope(rows[0]))).toBe(true)
	})

	it('reads note and file properties', () => {
		const s = scope(rows[0])
		expect(evaluate('status', s)).toBe('active')
		expect(evaluate('note.priority + 1', s)).toBe(3)
		expect(evaluate('file.name', s)).toBe('Alpha.md')
		expect(evaluate('file.basename', s)).toBe('Alpha')
		expect(evaluate('file.folder', s)).toBe('Projects')
		expect(evaluate('note["due-date"]', scope(rows[2]))).toBe('2027-02-01')
	})

	it('supports file functions', () => {
		const s = scope(rows[0])
		expect(evaluate('file.hasTag("project")', s)).toBe(true)
		expect(evaluate('file.hasTag("web")', s)).toBe(false)
		expect(evaluate('file.hasTag("#project/web", "x")', s)).toBe(true)
		expect(evaluate('file.inFolder("Projects")', s)).toBe(true)
		expect(evaluate('file.hasLink("People/Tom")', s)).toBe(true)
		expect(evaluate('file.hasLink("Tom")', s)).toBe(true)
		expect(evaluate('file.hasProperty("owner")', s)).toBe(true)
	})

	it('does date arithmetic with durations', () => {
		const s = scope(rows[0])
		expect(evaluate('date(due) < now() + "1 week"', s)).toBe(true)
		expect(evaluate('date(due) < now() + "1 day"', s)).toBe(false)
		expect(evaluate('file.mtime > now() - "2 hours"', s)).toBe(true)
		expect(evaluate('date(due).format("DD MMM YYYY")', s)).toBe('30 Dec 2026')
		expect(evaluate('date(due).year', s)).toBe(2026)
		expect(parseDuration('3d')).toBe(3 * 86_400_000)
		expect(parseDuration('2 weeks')).toBe(2 * 604_800_000)
	})

	it('supports strings, lists and if()', () => {
		const s = scope(rows[0])
		expect(evaluate('status.upper()', s)).toBe('ACTIVE')
		expect(evaluate('status.contains("act")', s)).toBe(true)
		expect(evaluate('["a", "b"].contains("b")', s)).toBe(true)
		expect(evaluate('file.tags.join(" ")', s)).toBe('#project #project/web')
		expect(evaluate('if(priority > 1, "high", "low")', s)).toBe('high')
		expect(evaluate('status.isEmpty()', s)).toBe(false)
		expect(evaluate('missing.isEmpty()', s)).toBe(true)
	})

	it('evaluates formulas that use other formulas, and detects cycles', () => {
		const s = scope(rows[0], { formulas: { double: 'priority * 2', quad: 'formula.double * 2', loop: 'formula.loop + 1' } })
		expect(evaluate('formula.quad', s)).toBe(8)
		expect(() => evaluate('formula.loop', s)).toThrow(/refers to itself/)
	})

	it('reports unsupported functions clearly', () => {
		expect(() => evaluate('somethingNew()', scope(rows[0]))).toThrow(/not supported yet/)
	})
})

describe('views', () => {
	const base = parseBase(`
filters:
  and:
    - file.inFolder("Projects")
formulas:
  urgency: 'if(status == "done", 0, 4 - priority)'
properties:
  formula.urgency:
    displayName: Urgency
views:
  - type: table
    name: Active
    filters: 'status != "done"'
    order: [file.basename, status, formula.urgency, owner]
    sort:
      - property: priority
        direction: DESC
    summaries:
      priority: Sum
  - type: list
    name: By status
    order: [file.name]
    groupBy:
      property: status
      direction: ASC
`)

	it('filters, orders columns, sorts and summarizes', () => {
		const result = evaluateBase(base, rows, { now })
		expect(result.views).toEqual(['Active', 'By status'])
		expect(result.columns.map((c) => c.label)).toEqual(['Name', 'status', 'Urgency', 'owner'])
		const paths = result.groups[0].rows.map((r) => r.path)
		expect(paths).toEqual(['Projects/Gamma.md', 'Projects/Alpha.md'])
		expect(result.groups[0].rows[1].cells['formula.urgency'].text).toBe('2')
		expect(result.groups[0].rows[1].cells['note.owner'].link).toBe('People/Tom.md')
		expect(result.summaries['note.priority'].text).toBe('5')
		expect(result.errors).toEqual([])
	})

	it('groups a list view', () => {
		const result = evaluateBase(base, rows, { view: 'By status', now })
		expect(result.viewType).toBe('list')
		expect(result.supportedType).toBe(true)
		expect(result.groups.map((g) => g.key?.text)).toEqual(['active', 'done'])
		expect(result.groups[0].rows.length).toBe(2)
	})

	it('flags view types it cannot draw', () => {
		const result = evaluateBase(parseBase('views:\n  - type: map\n    name: Places\n'), rows, { now })
		expect(result.viewType).toBe('map')
		expect(result.supportedType).toBe(false)
	})

	it('supports or/not filters and this', () => {
		const spec = parseBase(`
filters:
  or:
    - file.hasLink(this.file)
    - not:
        - file.hasTag("project")
`)
		const result = evaluateBase(spec, rows, { thisPath: 'Projects/Alpha.md', now })
		expect(result.groups[0].rows.map((r) => r.path).sort()).toEqual(['People/Tom.md', 'Projects/Gamma.md'])
	})

	it('collects filter errors without crashing', () => {
		const result = evaluateBase({ filters: 'status ==' }, rows, { now })
		expect(result.total).toBe(0)
		expect(result.errors[0]).toMatch(/Filter/)
	})
})
