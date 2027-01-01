# Plugins

NextWiki plugins are browser scripts that a Nextcloud admin installs. They are never loaded from a wiki folder, so pages can't run code that nobody checked.

## Installing

A plugin build is a folder with `main.js`, an optional `styles.css` and an optional `manifest.json` (`id`, `name`, `version`), the same layout as an Obsidian plugin build.

```sh
php occ nextwiki:plugin:install /path/to/build      # install or update
php occ nextwiki:plugin:list
php occ nextwiki:plugin:remove <id>
```

The app keeps a copy of the files in its data folder and records the script's hash. Browsers load the script with that hash as its integrity value, so a file changed on the server outside occ doesn't run. Installing again replaces the plugin.

Plugins run for every signed-in user who opens the wiki app. They don't run on the live public site or in the static export yet.

## Writing one

Copy [`types/nextwiki-plugin.d.ts`](../types/nextwiki-plugin.d.ts) into your repository. It is MIT licensed and has no dependency on NextWiki. Then register once the app is ready:

```ts
function start() {
	window.NextWiki!.register({
		id: 'my-plugin',
		sections: [/* blocks the plugin draws */],
		cardActions: [/* buttons on Bases cards */],
		protocolHandlers: { 'my-plugin': (params, helpers) => { /* obsidian://my-plugin?... */ } },
		editorExtensions: [/* CodeMirror extensions */],
		panels: [/* tabs or sections in the right sidebar */],
		pageHeaders: [/* bars above a page's content */],
	})
}
if (window.NextWiki) start()
else window.addEventListener('nextwiki:ready', start, { once: true })
```

Build it as a single script (IIFE). Use `window.NextWiki.codemirror` instead of bundling CodeMirror, so editor extensions share the editor's instances.

## The sidebar

NextWiki owns the right sidebar, beside the page like the navigation on the left. Its first tab, **Page**, shows the page's properties, its outline and the pages that link to it. Each of a plugin's `panels` becomes a tab of its own:

```ts
const stateTab = {
	id: 'my-state',
	title: 'State',
	icon: '<svg viewBox="0 0 24 24">…</svg>', // optional; a puzzle piece without it
	order: 20, // optional; Page is 0 and plugin tabs default to 10
	when: (page) => true, // optional; shows on every page without it
	// Optional: open the sidebar on this tab when such a page opens.
	autoOpen: (page) => typeof page.frontmatter.state === 'object' && page.frontmatter.state !== null,
	mount(el, ctx) { /* draw into el; return a cleanup function */ },
}
```

Set `placement: 'page'` to draw the panel as a section at the top of the Page tab instead of a tab of its own.

The sidebar starts closed. When a page opens, it opens by itself only if one of the panels that show for that page returns true from `autoOpen`, and it then shows that panel's tab. After that it stays as the reader leaves it until they open another page. The same panels show while editing, for the text being edited.

Writes go through `helpers.setProperties`, which changes only the given frontmatter keys, records a revision marked "plugin", and stays in the working copy until the next publish. Readers and the published view get `canWrite: false`; keep their changes in the browser.

Plugins can also keep rows in CSV and JSON data files, such as one row per attempt in an asset's data file. `helpers.readRows(path, pointer)` reads a file's rows from the working copy. `helpers.addRow(path, row)` adds a row, and `helpers.updateRows(path, { field, value }, patch)` changes every row whose field has that value, with null clearing a field. Both take `{ pointer, message }` options, where `pointer` is the dotted path to the list inside a JSON file, as in a base's `source: data.json#items`. The file keeps its format: in a CSV the delimiter, line endings and untouched rows stay as they were, new fields become new columns at the end, and a JSON file keeps its indentation. These writes aren't held until publish, because data files aren't pages; Nextcloud keeps their earlier versions. Like `setProperties`, they are rejected when `canWrite` is false.

A plugin that runs a script from the wiki folder (such as a custom directives file) must load it with `helpers.loadApprovedScript`, which returns it only if an editor approved that exact version in the wiki settings.

The wiki page doesn't allow `eval` or `new Function`, so a plugin can't run such a script as code, and Nextcloud 35 forbids eval on every page anyway. Plugins that evaluate expressions need to parse them themselves, as Plan B Extensions does.
