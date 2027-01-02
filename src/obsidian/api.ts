/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * A stand-in for the `obsidian` module, enough for community plugins that
 * add code block renderers, post processors, settings and small UI (menus,
 * notices, icons). The vault is read-only here: the wiki's own editor and
 * publish workflow own writes. What isn't supported warns once in the
 * console instead of throwing, so a plugin keeps whatever parts do work.
 */

import { showError, showInfo, showSuccess } from '@nextcloud/dialogs'
import { codeBlockProcessors, type CodeBlockProcessor, postProcessors, type PostProcessor, type ProcessorContext, settingTabs } from './registry.ts'
import { createEl } from './dom.ts'

export const apiVersion = '1.4.0'

const warned = new Set<string>()
export function unsupported(what: string): void {
	if (!warned.has(what)) {
		warned.add(what)
		console.warn(`NextWiki: Obsidian plugins can't use ${what} in the wiki yet.`)
	}
}

// ---------------------------------------------------------------- events

type Listener = (...args: unknown[]) => unknown
export interface EventRef {
	events: Events
	name: string
	fn: Listener
}

export class Events {
	private listeners = new Map<string, Set<Listener>>()
	on(name: string, fn: Listener): EventRef {
		let set = this.listeners.get(name)
		if (!set) {
			set = new Set()
			this.listeners.set(name, set)
		}
		set.add(fn)
		return { events: this, name, fn }
	}

	off(name: string, fn: Listener): void {
		this.listeners.get(name)?.delete(fn)
	}

	offref(ref: EventRef): void {
		ref.events.off(ref.name, ref.fn)
	}

	trigger(name: string, ...args: unknown[]): void {
		for (const fn of this.listeners.get(name) ?? []) {
			try {
				fn(...args)
			} catch (e) {
				console.warn('NextWiki: an Obsidian plugin event handler failed', e)
			}
		}
	}
}

// ---------------------------------------------------------------- components

export class Component {
	private cleanups: Array<() => void> = []
	private children: Component[] = []
	private loaded = false

	load(): void {
		if (this.loaded) {
			return
		}
		this.loaded = true
		this.onload()
		for (const child of this.children) {
			child.load()
		}
	}

	onload(): void {}

	unload(): void {
		if (!this.loaded) {
			return
		}
		this.loaded = false
		for (const child of this.children.splice(0)) {
			child.unload()
		}
		for (const cleanup of this.cleanups.splice(0).reverse()) {
			try {
				cleanup()
			} catch {
				// Keep going.
			}
		}
		this.onunload()
	}

	onunload(): void {}

	addChild<T extends Component>(child: T): T {
		this.children.push(child)
		if (this.loaded) {
			child.load()
		}
		return child
	}

	removeChild<T extends Component>(child: T): T {
		this.children = this.children.filter((c) => c !== child)
		child.unload()
		return child
	}

	register(cleanup: () => unknown): void {
		this.cleanups.push(() => {
			cleanup()
		})
	}

	registerEvent(ref: EventRef): void {
		this.register(() => ref.events.offref(ref))
	}

	registerDomEvent(el: EventTarget, type: string, listener: EventListener, options?: boolean | AddEventListenerOptions): void {
		el.addEventListener(type, listener, options)
		this.register(() => el.removeEventListener(type, listener, options))
	}

	registerInterval(id: number): number {
		this.register(() => window.clearInterval(id))
		return id
	}
}

export class MarkdownRenderChild extends Component {
	constructor(public containerEl: HTMLElement) {
		super()
	}
}

// ---------------------------------------------------------------- vault

export class TAbstractFile {
	vault!: Vault
	parent: TFolder | null = null
	constructor(public path: string) {}
	get name(): string {
		return this.path.split('/').pop() ?? this.path
	}
}

export class TFile extends TAbstractFile {
	stat = { ctime: 0, mtime: 0, size: 0 }
	get extension(): string {
		const match = /\.([^./]+)$/.exec(this.name)
		return match ? match[1].toLowerCase() : ''
	}

	get basename(): string {
		return this.name.replace(/\.[^./]+$/, '')
	}
}

export class TFolder extends TAbstractFile {
	children: TAbstractFile[] = []
	isRoot(): boolean {
		return this.path === '' || this.path === '/'
	}
}

export interface WikiFiles {
	/** Every file in the wiki, pages and attachments. */
	files(): string[]
	/** Text of a page or file in the current view, or null. */
	read(path: string): Promise<string | null>
	/** Properties of a page, if it is one. */
	frontmatter(path: string): Record<string, unknown> | undefined
	/** The page on screen. */
	activePath(): string | null
}

export class Vault extends Events {
	adapter: { read(path: string): Promise<string>, exists(path: string): Promise<boolean>, getResourcePath(path: string): string }
	constructor(private wiki: WikiFiles, private resource: (path: string) => string) {
		super()
		this.adapter = {
			read: (path) => this.readPath(path),
			exists: async (path) => this.wiki.files().includes(path),
			getResourcePath: (path) => this.resource(path),
		}
	}

	getName(): string {
		return 'wiki'
	}

	private fileAt(path: string): TFile {
		const file = new TFile(path)
		file.vault = this
		return file
	}

	getFiles(): TFile[] {
		return this.wiki.files().map((p) => this.fileAt(p))
	}

	getMarkdownFiles(): TFile[] {
		return this.getFiles().filter((f) => f.extension === 'md')
	}

	getAllLoadedFiles(): TAbstractFile[] {
		return this.getFiles()
	}

	getAbstractFileByPath(path: string): TAbstractFile | null {
		return this.wiki.files().includes(path) ? this.fileAt(path) : null
	}

	getFileByPath(path: string): TFile | null {
		return this.wiki.files().includes(path) ? this.fileAt(path) : null
	}

	getRoot(): TFolder {
		return new TFolder('')
	}

	private async readPath(path: string): Promise<string> {
		const text = await this.wiki.read(path)
		if (text === null) {
			throw new Error(`${path} could not be read`)
		}
		return text
	}

	read(file: TFile): Promise<string> {
		return this.readPath(file.path)
	}

	cachedRead(file: TFile): Promise<string> {
		return this.readPath(file.path)
	}

	getResourcePath(file: TFile): string {
		return this.resource(file.path)
	}

	private readOnly(what: string): Promise<never> {
		unsupported(`vault.${what} (the wiki saves through its own editor)`)
		return Promise.reject(new Error('The wiki is read-only for Obsidian plugins'))
	}

	create(): Promise<never> {
		return this.readOnly('create')
	}

	modify(): Promise<never> {
		return this.readOnly('modify')
	}

	process(): Promise<never> {
		return this.readOnly('process')
	}

	delete(): Promise<never> {
		return this.readOnly('delete')
	}

	rename(): Promise<never> {
		return this.readOnly('rename')
	}

	createFolder(): Promise<never> {
		return this.readOnly('createFolder')
	}
}

export class MetadataCache extends Events {
	constructor(private wiki: WikiFiles) {
		super()
	}

	getFileCache(file: TFile): { frontmatter?: Record<string, unknown> } | null {
		const frontmatter = this.wiki.frontmatter(file.path)
		return frontmatter === undefined ? null : { frontmatter }
	}

	getCache(path: string): { frontmatter?: Record<string, unknown> } | null {
		return this.getFileCache(new TFile(path))
	}

	getFirstLinkpathDest(linkpath: string): TFile | null {
		const files = this.wiki.files()
		const wanted = linkpath.replace(/#.*$/, '')
		const hit = files.find((p) => p === wanted || p === `${wanted}.md`)
			?? files.find((p) => p.endsWith(`/${wanted}`) || p.endsWith(`/${wanted}.md`))
		return hit ? new TFile(hit) : null
	}
}

export class Workspace extends Events {
	constructor(private wiki: WikiFiles) {
		super()
	}

	getActiveFile(): TFile | null {
		const path = this.wiki.activePath()
		return path ? new TFile(path) : null
	}

	onLayoutReady(callback: () => void): void {
		window.setTimeout(callback, 0)
	}

	getLeavesOfType(): never[] {
		return []
	}

	getActiveViewOfType(): null {
		return null
	}

	getLeaf(): never {
		unsupported('workspace leaves')
		throw new Error('Workspace leaves are not available in the wiki')
	}
}

export class App {
	vault: Vault
	metadataCache: MetadataCache
	workspace: Workspace
	fileManager = {
		processFrontMatter: () => {
			unsupported('fileManager.processFrontMatter')
			return Promise.reject(new Error('The wiki is read-only for Obsidian plugins'))
		},
	}

	constructor(wiki: WikiFiles, resource: (path: string) => string) {
		this.vault = new Vault(wiki, resource)
		this.metadataCache = new MetadataCache(wiki)
		this.workspace = new Workspace(wiki)
	}
}

// ---------------------------------------------------------------- plugins

export interface PluginManifest {
	id: string
	name: string
	version: string
	minAppVersion?: string
	description?: string
	author?: string
	dir?: string
}

export class Plugin extends Component {
	constructor(public app: App, public manifest: PluginManifest) {
		super()
	}

	async loadData(): Promise<unknown> {
		const raw = localStorage.getItem(`nextwiki.obsidian.${this.manifest.id}`)
		return raw === null ? null : JSON.parse(raw)
	}

	async saveData(data: unknown): Promise<void> {
		localStorage.setItem(`nextwiki.obsidian.${this.manifest.id}`, JSON.stringify(data ?? null))
	}

	registerMarkdownCodeBlockProcessor(language: string, handler: CodeBlockProcessor): void {
		const key = language.toLowerCase()
		codeBlockProcessors.set(key, { pluginId: this.manifest.id, handler })
		this.register(() => {
			if (codeBlockProcessors.get(key)?.handler === handler) {
				codeBlockProcessors.delete(key)
			}
		})
	}

	registerMarkdownPostProcessor(handler: PostProcessor): PostProcessor {
		const entry = { pluginId: this.manifest.id, handler }
		postProcessors.push(entry)
		this.register(() => {
			const i = postProcessors.indexOf(entry)
			if (i >= 0) {
				postProcessors.splice(i, 1)
			}
		})
		return handler
	}

	addSettingTab(tab: PluginSettingTab): void {
		const entry = {
			pluginId: this.manifest.id,
			name: this.manifest.name,
			show: (container: HTMLElement) => {
				container.replaceChildren(tab.containerEl)
				tab.containerEl.replaceChildren()
				tab.display()
				return () => tab.hide()
			},
		}
		settingTabs.push(entry)
		this.register(() => {
			const i = settingTabs.indexOf(entry)
			if (i >= 0) {
				settingTabs.splice(i, 1)
			}
		})
	}

	addCommand(command: { id: string, name: string }): typeof command {
		unsupported('commands')
		return command
	}

	addRibbonIcon(): HTMLElement {
		unsupported('ribbon icons')
		return createEl('div')
	}

	addStatusBarItem(): HTMLElement {
		unsupported('the status bar')
		return createEl('div')
	}

	registerView(): void {
		unsupported('custom views')
	}

	registerExtensions(): void {
		unsupported('opening file types')
	}

	registerEditorExtension(): void {
		unsupported('editor extensions (wiki plugins can add these)')
	}

	registerObsidianProtocolHandler(): void {
		unsupported('obsidian:// handlers (wiki plugins can add these)')
	}
}

// ---------------------------------------------------------------- settings UI

export class PluginSettingTab {
	containerEl: HTMLElement = createEl('div', { cls: 'nw-obsidian-settings' })
	constructor(public app: App, public plugin: Plugin) {}
	display(): void {}
	hide(): void {}
}

class ValueComponent<T> {
	protected changeHandlers: Array<(value: T) => unknown> = []
	disabled = false
	onChange(handler: (value: T) => unknown): this {
		this.changeHandlers.push(handler)
		return this
	}

	protected changed(value: T): void {
		for (const handler of this.changeHandlers) {
			handler(value)
		}
	}
}

export class TextComponent extends ValueComponent<string> {
	inputEl: HTMLInputElement
	constructor(containerEl: HTMLElement) {
		super()
		this.inputEl = createEl('input', { type: 'text', parent: containerEl })
		this.inputEl.addEventListener('input', () => this.changed(this.inputEl.value))
	}

	setValue(value: string): this {
		this.inputEl.value = value ?? ''
		return this
	}

	getValue(): string {
		return this.inputEl.value
	}

	setPlaceholder(text: string): this {
		this.inputEl.placeholder = text
		return this
	}

	setDisabled(disabled: boolean): this {
		this.inputEl.disabled = disabled
		return this
	}
}

export class TextAreaComponent extends ValueComponent<string> {
	inputEl: HTMLTextAreaElement
	constructor(containerEl: HTMLElement) {
		super()
		this.inputEl = createEl('textarea', { parent: containerEl })
		this.inputEl.addEventListener('input', () => this.changed(this.inputEl.value))
	}

	setValue(value: string): this {
		this.inputEl.value = value ?? ''
		return this
	}

	getValue(): string {
		return this.inputEl.value
	}

	setPlaceholder(text: string): this {
		this.inputEl.placeholder = text
		return this
	}
}

export class ToggleComponent extends ValueComponent<boolean> {
	toggleEl: HTMLInputElement
	constructor(containerEl: HTMLElement) {
		super()
		this.toggleEl = createEl('input', { type: 'checkbox', parent: containerEl })
		this.toggleEl.addEventListener('change', () => this.changed(this.toggleEl.checked))
	}

	setValue(value: boolean): this {
		this.toggleEl.checked = !!value
		return this
	}

	getValue(): boolean {
		return this.toggleEl.checked
	}

	setDisabled(disabled: boolean): this {
		this.toggleEl.disabled = disabled
		return this
	}

	setTooltip(text: string): this {
		this.toggleEl.title = text
		return this
	}
}

export class DropdownComponent extends ValueComponent<string> {
	selectEl: HTMLSelectElement
	constructor(containerEl: HTMLElement) {
		super()
		this.selectEl = createEl('select', { parent: containerEl })
		this.selectEl.addEventListener('change', () => this.changed(this.selectEl.value))
	}

	addOption(value: string, display: string): this {
		createEl('option', { text: display, value, parent: this.selectEl })
		return this
	}

	addOptions(options: Record<string, string>): this {
		for (const [value, display] of Object.entries(options)) {
			this.addOption(value, display)
		}
		return this
	}

	setValue(value: string): this {
		this.selectEl.value = value
		return this
	}

	getValue(): string {
		return this.selectEl.value
	}

	setDisabled(disabled: boolean): this {
		this.selectEl.disabled = disabled
		return this
	}
}

export class SliderComponent extends ValueComponent<number> {
	sliderEl: HTMLInputElement
	constructor(containerEl: HTMLElement) {
		super()
		this.sliderEl = createEl('input', { type: 'range', parent: containerEl })
		this.sliderEl.addEventListener('input', () => this.changed(Number(this.sliderEl.value)))
	}

	setLimits(min: number, max: number, step: number | 'any'): this {
		this.sliderEl.min = String(min)
		this.sliderEl.max = String(max)
		this.sliderEl.step = String(step)
		return this
	}

	setValue(value: number): this {
		this.sliderEl.value = String(value)
		return this
	}

	getValue(): number {
		return Number(this.sliderEl.value)
	}

	setDynamicTooltip(): this {
		return this
	}
}

export class ButtonComponent {
	buttonEl: HTMLButtonElement
	constructor(containerEl: HTMLElement) {
		this.buttonEl = createEl('button', { parent: containerEl, attr: { type: 'button' } })
	}

	setButtonText(text: string): this {
		this.buttonEl.textContent = text
		return this
	}

	setIcon(icon: string): this {
		setIcon(this.buttonEl, icon)
		return this
	}

	setTooltip(text: string): this {
		this.buttonEl.title = text
		this.buttonEl.setAttribute('aria-label', text)
		return this
	}

	setCta(): this {
		this.buttonEl.classList.add('mod-cta', 'primary')
		return this
	}

	setWarning(): this {
		this.buttonEl.classList.add('mod-warning')
		return this
	}

	setClass(cls: string): this {
		this.buttonEl.classList.add(cls)
		return this
	}

	setDisabled(disabled: boolean): this {
		this.buttonEl.disabled = disabled
		return this
	}

	onClick(handler: (e: MouseEvent) => unknown): this {
		this.buttonEl.addEventListener('click', (e) => handler(e))
		return this
	}
}

export class ExtraButtonComponent extends ButtonComponent {}

export class Setting {
	settingEl: HTMLElement
	infoEl: HTMLElement
	nameEl: HTMLElement
	descEl: HTMLElement
	controlEl: HTMLElement
	components: unknown[] = []

	constructor(containerEl: HTMLElement) {
		this.settingEl = createEl('div', { cls: 'setting-item nw-obsidian-setting', parent: containerEl })
		this.infoEl = createEl('div', { cls: 'setting-item-info', parent: this.settingEl })
		this.nameEl = createEl('div', { cls: 'setting-item-name', parent: this.infoEl })
		this.descEl = createEl('div', { cls: 'setting-item-description', parent: this.infoEl })
		this.controlEl = createEl('div', { cls: 'setting-item-control', parent: this.settingEl })
	}

	setName(name: string | DocumentFragment): this {
		this.nameEl.replaceChildren(name)
		return this
	}

	setDesc(desc: string | DocumentFragment): this {
		this.descEl.replaceChildren(desc)
		return this
	}

	setClass(cls: string): this {
		this.settingEl.classList.add(cls)
		return this
	}

	setHeading(): this {
		this.settingEl.classList.add('setting-item-heading')
		return this
	}

	setDisabled(disabled: boolean): this {
		this.settingEl.classList.toggle('is-disabled', disabled)
		return this
	}

	setTooltip(text: string): this {
		this.settingEl.title = text
		return this
	}

	private add<T>(component: T, cb: (c: T) => unknown): this {
		this.components.push(component)
		cb(component)
		return this
	}

	addText(cb: (c: TextComponent) => unknown): this {
		return this.add(new TextComponent(this.controlEl), cb)
	}

	addTextArea(cb: (c: TextAreaComponent) => unknown): this {
		return this.add(new TextAreaComponent(this.controlEl), cb)
	}

	addToggle(cb: (c: ToggleComponent) => unknown): this {
		return this.add(new ToggleComponent(this.controlEl), cb)
	}

	addDropdown(cb: (c: DropdownComponent) => unknown): this {
		return this.add(new DropdownComponent(this.controlEl), cb)
	}

	addSlider(cb: (c: SliderComponent) => unknown): this {
		return this.add(new SliderComponent(this.controlEl), cb)
	}

	addButton(cb: (c: ButtonComponent) => unknown): this {
		return this.add(new ButtonComponent(this.controlEl), cb)
	}

	addExtraButton(cb: (c: ExtraButtonComponent) => unknown): this {
		return this.add(new ExtraButtonComponent(this.controlEl), cb)
	}

	then(cb: (setting: this) => unknown): this {
		cb(this)
		return this
	}
}

// ---------------------------------------------------------------- small UI

export class Notice {
	noticeEl = createEl('div')
	constructor(message: string | DocumentFragment, _timeout?: number) {
		const text = typeof message === 'string' ? message : (message.textContent ?? '')
		if (/error|fail|could not|can't/i.test(text)) {
			showError(text)
		} else if (/copied|saved|done/i.test(text)) {
			showSuccess(text)
		} else {
			showInfo(text)
		}
	}

	setMessage(): this {
		return this
	}

	hide(): void {}
}

/**
 * Obsidian names Lucide icons. The wiki doesn't ship the whole icon set, so
 * common ones get a text glyph and the rest an empty, labelled space.
 */
const GLYPHS: Record<string, string> = {
	'copy': '⧉', 'clipboard': '⧉', 'clipboard-copy': '⧉', 'check': '✓', 'x': '✕', 'cross': '✕',
	'chevron-right': '›', 'chevron-left': '‹', 'chevron-down': '⌄', 'chevron-up': '⌃', 'right-triangle': '▸',
	'plus': '+', 'minus': '−', 'search': '⌕', 'trash': '🗑', 'trash-2': '🗑', 'pencil': '✎', 'edit': '✎',
	'external-link': '↗', 'link': '🔗', 'refresh-cw': '↻', 'rotate-cw': '↻', 'settings': '⚙', 'gear': '⚙',
	'more-horizontal': '⋯', 'more-vertical': '⋮', 'info': 'ⓘ', 'alert-triangle': '⚠', 'download': '⤓',
	'expand': '⤢', 'collapse': '⤡', 'maximize': '⤢', 'minimize': '⤡', 'list': '≡', 'code': '</>', 'braces': '{}',
	'folder': '📁', 'file': '📄', 'file-text': '📄', 'eye': '👁', 'filter': '⏷', 'sort-asc': '↑', 'sort-desc': '↓',
}

export function setIcon(parent: HTMLElement, iconId: string): void {
	parent.replaceChildren()
	const span = createEl('span', { cls: `svg-icon lucide-${iconId} nw-obsidian-icon`, attr: { 'aria-hidden': 'true', 'data-icon': iconId } })
	span.textContent = GLYPHS[iconId] ?? ''
	parent.appendChild(span)
}

export function getIcon(iconId: string): HTMLElement {
	const el = createEl('span')
	setIcon(el, iconId)
	return el
}

export function addIcon(): void {
	unsupported('custom icons')
}

export class MenuItem {
	el = createEl('button', { cls: 'nw-obsidian-menu-item', attr: { type: 'button' } })
	private handler: ((e: MouseEvent) => unknown) | null = null
	constructor(private menu: Menu) {
		this.el.addEventListener('click', (e) => {
			this.menu.hide()
			this.handler?.(e)
		})
	}

	setTitle(title: string | DocumentFragment): this {
		const label = this.el.querySelector('.nw-obsidian-menu-label') ?? createEl('span', { cls: 'nw-obsidian-menu-label', parent: this.el })
		label.replaceChildren(title)
		return this
	}

	setIcon(icon: string): this {
		const holder = createEl('span', { cls: 'nw-obsidian-menu-icon' })
		setIcon(holder, icon)
		this.el.prepend(holder)
		return this
	}

	setChecked(checked: boolean | null): this {
		this.el.classList.toggle('is-checked', !!checked)
		return this
	}

	setDisabled(disabled: boolean): this {
		this.el.disabled = disabled
		return this
	}

	setSection(): this {
		return this
	}

	onClick(handler: (e: MouseEvent) => unknown): this {
		this.handler = handler
		return this
	}
}

export class Menu {
	private el = createEl('div', { cls: 'nw-obsidian-menu', attr: { role: 'menu' } })
	private close = (e: Event) => {
		if (!this.el.contains(e.target as Node)) {
			this.hide()
		}
	}

	addItem(cb: (item: MenuItem) => unknown): this {
		const item = new MenuItem(this)
		cb(item)
		this.el.appendChild(item.el)
		return this
	}

	addSeparator(): this {
		createEl('hr', { parent: this.el })
		return this
	}

	showAtPosition(position: { x: number, y: number }): this {
		this.el.style.left = `${Math.round(position.x)}px`
		this.el.style.top = `${Math.round(position.y)}px`
		document.body.appendChild(this.el)
		window.setTimeout(() => document.addEventListener('mousedown', this.close), 0)
		return this
	}

	showAtMouseEvent(e: MouseEvent): this {
		return this.showAtPosition({ x: e.clientX, y: e.clientY })
	}

	hide(): this {
		document.removeEventListener('mousedown', this.close)
		this.el.remove()
		return this
	}

	onHide(cb: () => unknown): void {
		const hide = this.hide.bind(this)
		this.hide = () => {
			hide()
			cb()
			return this
		}
	}
}

export class Modal extends Component {
	containerEl = createEl('div', { cls: 'nw-obsidian-modal-bg' })
	modalEl = createEl('div', { cls: 'nw-obsidian-modal', attr: { role: 'dialog' } })
	titleEl = createEl('div', { cls: 'nw-obsidian-modal-title' })
	contentEl = createEl('div', { cls: 'nw-obsidian-modal-content' })
	constructor(public app: App) {
		super()
		this.modalEl.append(this.titleEl, this.contentEl)
		this.containerEl.appendChild(this.modalEl)
		this.containerEl.addEventListener('mousedown', (e) => {
			if (e.target === this.containerEl) {
				this.close()
			}
		})
	}

	open(): void {
		document.body.appendChild(this.containerEl)
		this.onOpen()
	}

	close(): void {
		this.containerEl.remove()
		this.onClose()
	}

	setTitle(title: string): this {
		this.titleEl.textContent = title
		return this
	}

	onOpen(): void {}
	onClose(): void {}
}

// ---------------------------------------------------------------- helpers

export const Platform = { isMobile: false, isMobileApp: false, isDesktop: true, isDesktopApp: false, isMacOS: navigator.platform.startsWith('Mac'), isWin: navigator.platform.startsWith('Win'), isLinux: /Linux/.test(navigator.platform), isIosApp: false, isAndroidApp: false, isPhone: false, isTablet: false, isSafari: /^((?!chrome|android).)*safari/i.test(navigator.userAgent) }

export function normalizePath(path: string): string {
	return path.replace(/\\/g, '/').replace(/\/+/g, '/').replace(/^\/|\/$/g, '') || '/'
}

export function debounce<A extends unknown[]>(fn: (...args: A) => unknown, wait = 0, resetTimer = false): ((...args: A) => void) & { cancel(): void, run(): void } {
	let timer: number | undefined
	let lastArgs: A | null = null
	const run = () => {
		timer = undefined
		if (lastArgs) {
			const args = lastArgs
			lastArgs = null
			fn(...args)
		}
	}
	const debounced = ((...args: A) => {
		lastArgs = args
		if (timer !== undefined && !resetTimer) {
			return
		}
		window.clearTimeout(timer)
		timer = window.setTimeout(run, wait)
	}) as ((...args: A) => void) & { cancel(): void, run(): void }
	debounced.cancel = () => {
		window.clearTimeout(timer)
		timer = undefined
		lastArgs = null
	}
	debounced.run = run
	return debounced
}

export async function requestUrl(request: string | { url: string, method?: string, headers?: Record<string, string>, body?: string }): Promise<{ status: number, text: string, json: unknown, headers: Record<string, string>, arrayBuffer: ArrayBuffer }> {
	const r = typeof request === 'string' ? { url: request } : request
	const response = await fetch(r.url, { method: r.method ?? 'GET', headers: r.headers, body: r.body })
	const buffer = await response.arrayBuffer()
	const text = new TextDecoder().decode(buffer)
	let json: unknown = null
	try {
		json = JSON.parse(text)
	} catch {
		// Not JSON.
	}
	const headers: Record<string, string> = {}
	response.headers.forEach((value, key) => {
		headers[key] = value
	})
	return { status: response.status, text, json, headers, arrayBuffer: buffer }
}

export function parseYaml(): never {
	unsupported('parseYaml')
	throw new Error('parseYaml is not available in the wiki')
}

export function stringifyYaml(): never {
	unsupported('stringifyYaml')
	throw new Error('stringifyYaml is not available in the wiki')
}

export class MarkdownRenderer {
	/** Renders markdown with the wiki's renderer (set by the host). */
	static renderer: ((markdown: string, sourcePath: string) => Promise<string>) | null = null

	static async render(_app: App, markdown: string, el: HTMLElement, sourcePath: string, _component?: Component): Promise<void> {
		if (!MarkdownRenderer.renderer) {
			el.textContent = markdown
			return
		}
		el.innerHTML = await MarkdownRenderer.renderer(markdown, sourcePath)
	}

	static renderMarkdown(markdown: string, el: HTMLElement, sourcePath: string, component: Component): Promise<void> {
		return MarkdownRenderer.render(null as unknown as App, markdown, el, sourcePath, component)
	}
}

export class ItemView extends Component {
	constructor() {
		super()
		unsupported('custom views')
	}
}

export class FileView extends ItemView {}
export class TextFileView extends FileView {}
export class WorkspaceLeaf {}
export class MarkdownView {}
export class Editor {}
export class FuzzySuggestModal extends Modal {}
export class SuggestModal extends Modal {}
export class AbstractInputSuggest {}

export type { ProcessorContext as MarkdownPostProcessorContext }

export const moment = undefined
