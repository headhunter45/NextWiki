/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The DOM helpers Obsidian adds to every element (`createDiv`, `empty`,
 * `setText`, `toggleClass`, ...), which community plugins use everywhere.
 * Installed only when an Obsidian plugin is loaded, and never over a
 * method the browser or another script already defines.
 */

export interface DomElementInfo {
	cls?: string | string[]
	text?: string | DocumentFragment
	attr?: Record<string, string | number | boolean | null>
	title?: string
	parent?: Node
	value?: string
	type?: string
	prepend?: boolean
	placeholder?: string
	href?: string
}

type Callback<T> = ((el: T) => void) | undefined

function apply<T extends HTMLElement>(el: T, info?: DomElementInfo | string, callback?: Callback<T>): T {
	const o: DomElementInfo = typeof info === 'string' ? { cls: info } : (info ?? {})
	if (o.cls) {
		el.className = Array.isArray(o.cls) ? o.cls.join(' ') : o.cls
	}
	if (o.text !== undefined) {
		if (typeof o.text === 'string') {
			el.textContent = o.text
		} else {
			el.appendChild(o.text)
		}
	}
	for (const [key, value] of Object.entries(o.attr ?? {})) {
		if (value === null || value === false) {
			el.removeAttribute(key)
		} else {
			el.setAttribute(key, value === true ? '' : String(value))
		}
	}
	if (o.title !== undefined) {
		el.title = o.title
	}
	for (const key of ['value', 'type', 'placeholder', 'href'] as const) {
		if (o[key] !== undefined) {
			el.setAttribute(key, o[key] as string)
			if (key === 'value') {
				(el as unknown as HTMLInputElement).value = o.value as string
			}
		}
	}
	if (o.parent) {
		if (o.prepend) {
			o.parent.insertBefore(el, o.parent.firstChild)
		} else {
			o.parent.appendChild(el)
		}
	}
	callback?.(el)
	return el
}

export function createEl<K extends keyof HTMLElementTagNameMap>(tag: K, info?: DomElementInfo | string, callback?: Callback<HTMLElementTagNameMap[K]>): HTMLElementTagNameMap[K] {
	return apply(document.createElement(tag), info, callback)
}

function define(target: object, name: string, value: unknown): void {
	if (!(name in target)) {
		Object.defineProperty(target, name, { value, writable: true, configurable: true })
	}
}

let installed = false

export function installDomHelpers(): void {
	if (installed) {
		return
	}
	installed = true
	const node = Node.prototype as unknown as Record<string, unknown>
	const element = Element.prototype as unknown as Record<string, unknown>
	const html = HTMLElement.prototype as unknown as Record<string, unknown>
	const nodeCreate = function (this: Node, tag: keyof HTMLElementTagNameMap, info?: DomElementInfo | string, callback?: Callback<HTMLElement>) {
		const o = typeof info === 'string' ? { cls: info } : (info ?? {})
		const el = createEl(tag, { ...o, parent: undefined }, undefined)
		if (o.prepend) {
			this.insertBefore(el, this.firstChild)
		} else {
			this.appendChild(el)
		}
		callback?.(el)
		return el
	}
	define(node, 'createEl', nodeCreate)
	define(node, 'createDiv', function (this: Node, info?: DomElementInfo | string, callback?: Callback<HTMLElement>) {
		return nodeCreate.call(this, 'div', info, callback)
	})
	define(node, 'createSpan', function (this: Node, info?: DomElementInfo | string, callback?: Callback<HTMLElement>) {
		return nodeCreate.call(this, 'span', info, callback)
	})
	define(node, 'empty', function (this: Node) {
		while (this.firstChild) {
			this.removeChild(this.firstChild)
		}
	})
	define(node, 'detach', function (this: Node) {
		this.parentNode?.removeChild(this)
	})
	define(node, 'appendText', function (this: Node, text: string) {
		this.appendChild(document.createTextNode(text))
	})
	define(element, 'setText', function (this: Element, text: string | DocumentFragment) {
		if (typeof text === 'string') {
			this.textContent = text
		} else {
			this.replaceChildren(text)
		}
	})
	define(element, 'addClass', function (this: Element, ...classes: string[]) {
		this.classList.add(...classes.flatMap((c) => c.split(/\s+/)).filter(Boolean))
	})
	define(element, 'addClasses', function (this: Element, classes: string[]) {
		this.classList.add(...classes)
	})
	define(element, 'removeClass', function (this: Element, ...classes: string[]) {
		this.classList.remove(...classes.flatMap((c) => c.split(/\s+/)).filter(Boolean))
	})
	define(element, 'removeClasses', function (this: Element, classes: string[]) {
		this.classList.remove(...classes)
	})
	define(element, 'toggleClass', function (this: Element, classes: string | string[], value: boolean) {
		for (const c of Array.isArray(classes) ? classes : [classes]) {
			this.classList.toggle(c, value)
		}
	})
	define(element, 'hasClass', function (this: Element, c: string) {
		return this.classList.contains(c)
	})
	define(element, 'setAttr', function (this: Element, name: string, value: string | number | boolean | null) {
		if (value === null || value === false) {
			this.removeAttribute(name)
		} else {
			this.setAttribute(name, value === true ? '' : String(value))
		}
	})
	define(element, 'setAttrs', function (this: Element, attrs: Record<string, string | number | boolean | null>) {
		for (const [name, value] of Object.entries(attrs)) {
			(this as unknown as { setAttr(n: string, v: unknown): void }).setAttr(name, value)
		}
	})
	define(element, 'getText', function (this: Element) {
		return this.textContent ?? ''
	})
	define(element, 'find', function (this: Element, selector: string) {
		return this.querySelector(selector)
	})
	define(element, 'findAll', function (this: Element, selector: string) {
		return Array.from(this.querySelectorAll(selector))
	})
	define(html, 'hide', function (this: HTMLElement) {
		this.style.display = 'none'
	})
	define(html, 'show', function (this: HTMLElement) {
		this.style.display = ''
	})
	define(html, 'toggle', function (this: HTMLElement, show: boolean) {
		this.style.display = show ? '' : 'none'
	})
	define(html, 'isShown', function (this: HTMLElement) {
		return this.style.display !== 'none'
	})
	define(html, 'setCssStyles', function (this: HTMLElement, styles: Partial<CSSStyleDeclaration>) {
		Object.assign(this.style, styles)
	})
	define(html, 'onClickEvent', function (this: HTMLElement, listener: (e: MouseEvent) => void) {
		this.addEventListener('click', listener)
	})
	const w = window as unknown as Record<string, unknown>
	define(w, 'createEl', createEl)
	define(w, 'createDiv', (info?: DomElementInfo | string, callback?: Callback<HTMLDivElement>) => createEl('div', info, callback))
	define(w, 'createSpan', (info?: DomElementInfo | string, callback?: Callback<HTMLSpanElement>) => createEl('span', info, callback))
	define(w, 'createFragment', (callback?: (f: DocumentFragment) => void) => {
		const fragment = document.createDocumentFragment()
		callback?.(fragment)
		return fragment
	})
	define(w, 'activeDocument', document)
	define(w, 'activeWindow', window)
}
