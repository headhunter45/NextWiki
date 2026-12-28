# Changelog for v0.1.0

<!--
  Release notes for the next release. Write Markdown below this comment.
  Everything under the header (HTML comments excluded) becomes the GitHub release
  notes; the release version itself comes from the tag. See AGENTS.md.
-->

The first release.

## Added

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
- Runs on Nextcloud 32 to 35. The wiki page doesn't allow `eval`, so plugins
  must not need it.
