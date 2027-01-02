# Changelog for 0.1.1

<!--
  Release notes for the next release. Write Markdown below this comment.
  Everything under the header (HTML comments excluded) becomes the GitHub release
  notes; the release version itself comes from the tag. See AGENTS.md.
-->

## Added

- Release builds that can be signed and published to the Nextcloud app store.
- Move a page to the Nextcloud trash from its page menu. Readers keep the published
  page until the deletion is published.
- Changes to publish can show changes in their folders. Ticking a folder selects
  every change below it, folders open and close, and each page shows what kind
  of change it has. The list or folder choice is remembered.
- Publishing more than 200 changes at once runs on the server in chunks of 100.
  Changes to publish shows a progress bar and leaves those pages out of the list
  until they are done, and the publish carries on in the background if you leave
  the page. Updating to this version adds a database table, so run `occ upgrade`.
- When the desktop client leaves a conflicting copy of a page, editors see a banner
  on the page. It shows the differences and can keep the page, use the copy, or
  merge the two, and then moves the copy to the trash.
- Share links in the wiki settings show the published pages of the whole wiki or
  one folder to anyone with the link, with an optional password and expiry date.
  They work even when the public site is off, and never show the working copy.
- The editor fits phones: one pane at a time, a toolbar that stays at the top, and
  a format bar for bold, italic, headings, lists, checklists, page links, photos
  and files, and undo.
- Embedded 3D models (`![[ship.glb]]`, `.gltf` and `.stl`) show in a viewer you
  can turn and zoom, on wiki and public pages. Publishing a `.gltf` takes its
  buffers and textures along. The static export keeps a download link.
- Adding a wiki no longer waits for every page to be read. The wiki opens at once,
  its pages are read 100 at a time in the background, and the wiki shows how far it
  is, with pages appearing as they are read. Reindexing from the wiki settings works
  the same way.
- Nextcloud's search finds wiki pages by title, path or tag. Editors find pages as
  they are, and readers find only published pages.
- Bases list views: each result is a list item with its first property as the link
  and the rest after it. The view can set `markers` (bullet, number or none),
  `separator`, and `indentProperties` to put each property on its own line.
- Plugins can read, add and change rows of CSV and JSON data files with
  `helpers.readRows`, `helpers.addRow` and `helpers.updateRows`. The file keeps its
  format: untouched CSV rows stay as written, and JSON keeps its indentation.
- Wiki settings can publish every save, for personal wikis. Saves from the web,
  Obsidian or the Files app go live at once, and deletes and moves do too.
- A page's `permalink` property sets its address on the public site, share links
  and the static export, and each entry in `aliases` redirects there, as in
  Obsidian Publish. Old paths redirect too. Both take effect when the page is
  published.
- Wiki settings can thin old versions once a day, like Nextcloud's file versions:
  every version from the last week, one a day for a month, then one a week.
  Published, named, first and current versions always stay. Keeping every
  version stays the default.
- Editing a wiki in Obsidian is documented as a supported way to work. Changes to
  publish and the page header mark changes saved outside the wiki editor.
- Some Obsidian community plugins run in the wiki unchanged, through a
  compatibility layer: code block and post processors, settings tabs, notices,
  menus and Obsidian's DOM helpers. JSON Inspector works this way. See
  docs/plugins.md for what is and isn't covered.

## Changed

- Building NextWiki now needs Node 24 and npm 11, in CI and locally. CI and release
  builds read the version from `.nvmrc`.
- The right sidebar sits beside the page like the navigation on the left, with
  its own scrolling, and the page uses the width it has. It starts closed and
  opens by itself only when a plugin asks, such as a state inspector on a page
  with state. Its Page tab holds properties, the outline and links to the page,
  and plugins can add tabs of their own.
- The right sidebar's button matches the navigation's on the left: the same dock
  icon whether the sidebar is open or closed, at the top right of the page, with
  room kept for it so it no longer covers the page's menu. On Nextcloud 34 and
  later the sidebar shares the navigation's frosted background.

## Fixed

- Changes to publish stays quick with thousands of changes: it draws only the rows in
  view, and ticking a box or typing a message no longer redraws the whole list.
  Shift-click selects a range.
- Publishing many changes at once is faster: the file list, the wiki folder and
  attachments linked from several pages are fetched once per publish, and pages
  are written 100 to a database transaction.
- Publishing no longer fails the whole batch with "The page has no revision to
  publish yet". A page left without a saved version by a failed index gets one
  from its file when it is published, a page that still can't be published is
  skipped with a warning, and indexing now stores a page and its first version
  together so this can't happen again.
