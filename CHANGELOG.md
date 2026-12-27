<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Changelog

All notable changes to NextWiki are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-27

The first release.

### Added

- Wikis from any folder in Nextcloud Files, in user folders and Team folders.
  The folder stays a plain Obsidian vault. Access follows Nextcloud shares.
- Edit, save and publish. The `.md` file holds the saved working copy, and
  readers see the published version until the next publish, including
  property changes, renames and deletions.
- Page history in an app-owned revision store, with restore. Attachments a
  page uses are kept with each publish, so a published page keeps showing them.
- An Obsidian-style editor with live preview, source with a preview beside it,
  and reading view. Link completion, link previews on hover, file paste and
  drop, and personal drafts of unsaved edits. Frontmatter folds to one line.
- Obsidian syntax: wikilinks, embeds and transclusion, callouts, properties,
  tags, and Bases as tables and cards. Bases can also list the records of CSV
  and JSON data files.
- A side column with properties, a table of contents, backlinks and plugin
  panels. It can be collapsed.
- Public read-only pages, and a static site export of the published pages
  with sortable Bases tables and search.
- Plugins: `occ nextwiki:plugin:install`, `list` and `remove`, a plugin
  interface (v2) on `window.NextWiki` with its TypeScript types in
  `types/nextwiki-plugin.d.ts`, and docs in `docs/plugins.md`.
- `occ nextwiki:import` for existing vaults.
- The build shown under NextWiki settings in the navigation.

[0.1.0]: https://github.com/headhunter45/NextWiki/releases/tag/v0.1.0
