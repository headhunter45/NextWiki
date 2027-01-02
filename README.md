# NextWiki

A markdown wiki app for Nextcloud that stays compatible with Obsidian vaults.

Each wiki is a plain Obsidian vault folder in Nextcloud Files. The app adds what a vault lacks for team documentation:

- **Page and attachment history** in an app-owned revision store.
- **Edit, save, publish**, Confluence-style: readers see the published version; edits, renames and deletions wait for the next publish.
- **Obsidian-style editing**: live preview, source and reading modes, `[[` autocomplete for pages, headings and blocks, and transclusion.
- **Obsidian compatibility**: wikilinks, embeds, callouts, properties, tags and Bases (`.base` files, table and cards views), plus CSV and JSON data files as Bases sources.
- **Plugins** through `window.NextWiki`: block renderers for directives, Bases card buttons, `obsidian://` link handlers, editor extensions and tabs in the right sidebar.
- **Sharing through Nextcloud**: read-write share users edit and publish, read-only users read. Works in user folders and Team folders.
- **Static site export** of the public pages into a folder outside the wiki, with sortable Bases tables. An optional live public site serves the same pages.
- **Share links** to the published pages of the whole wiki or one folder, with an optional password and expiry date, from the wiki settings.
- **Works alongside Obsidian**: open the same folder as a vault and edit there; see [docs/obsidian.md](docs/obsidian.md).

Status: MVP in progress, not yet tested on a live server. See [docs/design.md](docs/design.md) for the design and MVP scope.

## Installing

Each [GitHub release](https://github.com/headhunter45/NextWiki/releases) has the app as `nextwiki-<version>.tar.gz`. Unpack it into your Nextcloud's `apps` or `custom_apps` folder and enable it:

```sh
tar -xzf nextwiki-<version>.tar.gz -C /path/to/nextcloud/custom_apps
php occ app:enable nextwiki
```

## Development

Requirements: Nextcloud 32 to 35, PHP 8.2 or later, Node 24 to build.

Moving an existing vault in, with its git history: see [docs/import.md](docs/import.md). Installing and writing plugins: see [docs/plugins.md](docs/plugins.md).

```sh
# in your Nextcloud apps (or apps-extra) folder
git clone https://github.com/headhunter45/NextWiki.git nextwiki
cd nextwiki
composer install
npm ci
npm run build        # or: npm run dev, to rebuild on change
php ../../occ app:enable nextwiki
```

Checks:

```sh
composer run test:unit   # PHPUnit
composer run psalm       # static analysis against the OCP API
npm test                 # Vitest: renderer, Bases, merge, page tree
npx vue-tsc --noEmit     # type check
```

Releases are made from Git tags; [AGENTS.md](AGENTS.md) has the steps.

Code layout:

- `lib/`: the PHP backend (file listener, revision store, index, API)
- `src/render/`: the markdown renderer and Bases engine, shared by every view
- `src/`: the Vue 3 web UI (`src/editor/` for the CodeMirror live preview, `src/plugins.ts` for the plugin interface, `src/export.ts` for the static export)
- `export/`: the stylesheet and script copied into every static export
- `scripts/`: tools that run outside Nextcloud, such as the git history export

## Task tracking

Tasks live in the repository under `.ot/tasks/`, managed with [Open Tasks](https://github.com/headhunter45/opentasks).

```sh
./oat task list
./oat task list -s planned
./oat task create "Title" --type feature --size medium
./oat check
```

## License

Copyright (C) 2026 Tom Hicks <headhunter3@gmail.com>

This program is free software: you can redistribute it and/or modify it under the terms of the GNU Affero General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the [GNU Affero General Public License](LICENSE) for more details.

SPDX-License-Identifier: AGPL-3.0-or-later
