/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Parser for the Bases expression language used in filters and formulas,
 * e.g. `file.inFolder("Projects") && status != "done"` or
 * `if(due < now() + "1 week", "soon", "")`.
 */

export type Expr =
	| { kind: 'literal', value: unknown }
	| { kind: 'ident', name: string }
	| { kind: 'member', object: Expr, name: string }
	| { kind: 'index', object: Expr, index: Expr }
	| { kind: 'call', callee: Expr, args: Expr[] }
	| { kind: 'unary', op: '!' | '-', operand: Expr }
	| { kind: 'binary', op: string, left: Expr, right: Expr }
	| { kind: 'array', items: Expr[] }

type Token =
	| { type: 'num', value: number }
	| { type: 'str', value: string }
	| { type: 'ident', value: string }
	| { type: 'op', value: string }
	| { type: 'eof' }

export class ExprError extends Error {}

const OPERATORS = ['&&', '||', '==', '!=', '>=', '<=', '>', '<', '+', '-', '*', '/', '%', '!', '(', ')', '[', ']', ',', '.']

function tokenize(source: string): Token[] {
	const tokens: Token[] = []
	let i = 0
	while (i < source.length) {
		const ch = source[i]
		if (/\s/.test(ch)) {
			i++
			continue
		}
		if (/[0-9]/.test(ch) || (ch === '.' && /[0-9]/.test(source[i + 1] ?? ''))) {
			const match = source.slice(i).match(/^\d*\.?\d+(?:[eE][+-]?\d+)?/)!
			tokens.push({ type: 'num', value: Number(match[0]) })
			i += match[0].length
			continue
		}
		if (ch === '"' || ch === "'") {
			let value = ''
			let j = i + 1
			while (j < source.length && source[j] !== ch) {
				if (source[j] === '\\' && j + 1 < source.length) {
					const next = source[j + 1]
					value += next === 'n' ? '\n' : next === 't' ? '\t' : next
					j += 2
					continue
				}
				value += source[j]
				j++
			}
			if (j >= source.length) {
				throw new ExprError('Unclosed string')
			}
			tokens.push({ type: 'str', value })
			i = j + 1
			continue
		}
		if (/[\p{L}_$]/u.test(ch)) {
			const match = source.slice(i).match(/^[\p{L}_$][\p{L}\p{N}_$]*/u)!
			tokens.push({ type: 'ident', value: match[0] })
			i += match[0].length
			continue
		}
		const op = OPERATORS.find((o) => source.startsWith(o, i))
		if (op) {
			tokens.push({ type: 'op', value: op })
			i += op.length
			continue
		}
		throw new ExprError(`Unexpected character "${ch}"`)
	}
	tokens.push({ type: 'eof' })
	return tokens
}

const PRECEDENCE: Record<string, number> = {
	'||': 1,
	'&&': 2,
	'==': 3,
	'!=': 3,
	'<': 4,
	'>': 4,
	'<=': 4,
	'>=': 4,
	'+': 5,
	'-': 5,
	'*': 6,
	'/': 6,
	'%': 6,
}

class Parser {
	private pos = 0
	constructor(private tokens: Token[]) {}

	parse(): Expr {
		const expr = this.expression(0)
		if (this.peek().type !== 'eof') {
			throw new ExprError('Unexpected text after the expression')
		}
		return expr
	}

	private peek(): Token {
		return this.tokens[this.pos]
	}

	private next(): Token {
		return this.tokens[this.pos++]
	}

	private isOp(value: string): boolean {
		const t = this.peek()
		return t.type === 'op' && t.value === value
	}

	private expect(value: string): void {
		if (!this.isOp(value)) {
			throw new ExprError(`Expected "${value}"`)
		}
		this.pos++
	}

	private expression(minPrec: number): Expr {
		let left = this.unary()
		for (;;) {
			const t = this.peek()
			if (t.type !== 'op' || PRECEDENCE[t.value] === undefined || PRECEDENCE[t.value] < minPrec) {
				break
			}
			const prec = PRECEDENCE[t.value]
			this.pos++
			const right = this.expression(prec + 1)
			left = { kind: 'binary', op: t.value, left, right }
		}
		return left
	}

	private unary(): Expr {
		if (this.isOp('!')) {
			this.pos++
			return { kind: 'unary', op: '!', operand: this.unary() }
		}
		if (this.isOp('-')) {
			this.pos++
			return { kind: 'unary', op: '-', operand: this.unary() }
		}
		return this.postfix(this.primary())
	}

	private postfix(expr: Expr): Expr {
		for (;;) {
			if (this.isOp('.')) {
				this.pos++
				const t = this.next()
				if (t.type !== 'ident') {
					throw new ExprError('Expected a property name after "."')
				}
				expr = { kind: 'member', object: expr, name: t.value }
			} else if (this.isOp('(')) {
				this.pos++
				const args: Expr[] = []
				if (!this.isOp(')')) {
					do {
						args.push(this.expression(0))
					} while (this.isOp(',') && this.next())
				}
				this.expect(')')
				expr = { kind: 'call', callee: expr, args }
			} else if (this.isOp('[')) {
				this.pos++
				const index = this.expression(0)
				this.expect(']')
				expr = { kind: 'index', object: expr, index }
			} else {
				return expr
			}
		}
	}

	private primary(): Expr {
		const t = this.next()
		switch (t.type) {
		case 'num':
		case 'str':
			return { kind: 'literal', value: t.value }
		case 'ident':
			if (t.value === 'true' || t.value === 'false') {
				return { kind: 'literal', value: t.value === 'true' }
			}
			if (t.value === 'null') {
				return { kind: 'literal', value: null }
			}
			return { kind: 'ident', name: t.value }
		case 'op':
			if (t.value === '(') {
				const inner = this.expression(0)
				this.expect(')')
				return inner
			}
			if (t.value === '[') {
				const items: Expr[] = []
				if (!this.isOp(']')) {
					do {
						items.push(this.expression(0))
					} while (this.isOp(',') && this.next())
				}
				this.expect(']')
				return { kind: 'array', items }
			}
			throw new ExprError(`Unexpected "${t.value}"`)
		default:
			throw new ExprError('The expression ended too early')
		}
	}
}

const cache = new Map<string, Expr>()

export function parseExpr(source: string): Expr {
	const cached = cache.get(source)
	if (cached) {
		return cached
	}
	const expr = new Parser(tokenize(source)).parse()
	if (cache.size > 500) {
		cache.clear()
	}
	cache.set(source, expr)
	return expr
}
