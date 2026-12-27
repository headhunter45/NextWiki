# NextWiki

A markdown wiki app for Nextcloud that stays compatible with Obsidian vaults.

Each wiki is a plain Obsidian vault folder in Nextcloud Files. The app adds what a vault lacks for team documentation:

- **Page and attachment history** in an app-owned revision store.
- **A published version and a working draft**, Confluence-style. Editors work on the draft with a live preview, then publish.
- **Obsidian compatibility**: wikilinks, embeds, callouts, properties, tags and Bases (`.base` files), plus a plugin interface for custom directives.
- **Public read-only pages** rendered from published revisions only.

Status: design phase. See [docs/design.md](docs/design.md) for the design and MVP scope.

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
