# Markdown wiki for Nextcloud: design

Last updated: 2026-12-27. The working copy of this design lives in a Claude Doc; this file is a snapshot.

## Recommendations at a glance

Keep each wiki as a plain Obsidian vault folder in Nextcloud Files, treat that file as the shared working copy, and let the app own the history: an append-only revision store where “published” is a pinned revision. Everything else follows from that choice.

| Question | Recommendation | Main reason |
| --- | --- | --- |
| How to store pages | A normal folder in Files that Obsidian opens as a vault. No hidden draft copies inside it. | Obsidian, the desktop client and WebDAV all work on plain files with zero glue. |
| How to store attachments | An `attachments/` folder per wiki, read from `.obsidian/app.json`. | Matches what Obsidian already writes, so links resolve the same in both places. |
| How to track versions | An app-owned revision store (DB table plus content-addressed blobs in app data). Leave Nextcloud versions on as a safety net. | Nextcloud versions get pruned and are per-file; git needs a local filesystem Nextcloud can’t promise. |
| Draft vs published | The vault file is the draft everyone edits. Publishing pins the current revision. Readers and the public see the pinned one. | Obsidian edits never fight the workflow, and nothing has to sync a hidden draft. |
| Web editing | A CodeMirror 6 source editor with a side-by-side preview, autosaving to a private per-user draft until you press Save or Publish. | Keeps Obsidian syntax byte-for-byte. Nextcloud Text would rewrite it. |
| Sync with Obsidian | Nextcloud desktop client on the Mac, Remotely Save (WebDAV) on mobile. The app handles conflicts; it doesn’t run its own sync protocol. | Both tools already exist and work on plain files. |
| Rendering | One TypeScript renderer built on unified/remark, used by the editor preview, the reader, public pages and static export. | One parser means the preview never disagrees with the published page. |
| Bases | Server builds a frontmatter index; the client evaluates the `.base` file. Ship the table view first. | Bases needs every note’s properties, which only the server can see cheaply. |
| Public publishing | A per-wiki public site served from published revisions only, with `publish: true` in the page’s published frontmatter. Static export later. | Same property Obsidian Publish uses, and nothing unpublished can leak. |

## Goals and constraints

The design has to satisfy five goals at once, and the hard part is that Obsidian and the web app edit the same files.

1. **Versioned pages and attachments.** Every change is recoverable, and a published page shows exactly the attachments it had when it was published.
2. **Obsidian compatibility.** Wikilinks, embeds, callouts, properties (YAML frontmatter), tags, `.base` files and the custom directive plugins all round-trip without the app rewriting them.
3. **Confluence-style workflow.** Readers see a published version. Editors work on a separate draft with a preview, then publish.
4. **Sync with Obsidian.** A vault can be opened and edited in Obsidian on the Mac and ideally on mobile.
5. **Public read-only pages.** The whole wiki or chosen pages can be published as rendered pages for anonymous visitors.

Constraints from Nextcloud itself:

- Storage is abstracted. A user’s files may sit on local disk, S3 primary storage, external storage or a Team folder, so the app must use the Files API and never assume a local path.
- The app is PHP on the server and Vue/TypeScript in the browser. Anything that must run on every request (public pages, indexing) has to work in PHP or be precomputed.
- Current stable is Nextcloud 35, with 34, 33 and 32 still maintained. The app targets 33 to 35.

## Prior art and what to borrow

No existing tool covers all five goals, but each one solves a piece worth copying.

| Project | What it does | Borrow | Avoid |
| --- | --- | --- | --- |
| [Nextcloud Collectives](https://docs.nextcloud.com/server/stable/user_manual/en/collectives/markdown_files.html) | Team wiki app. Pages are markdown in a hidden `.Collectives` folder, edited with Nextcloud Text. History uses Nextcloud versions, with named versions and authors. | Public page shares with passwords, several shares per collective ([changelog](https://www.github.com/nextcloud/collectives/blob/main/CHANGELOG.md)). Unified search integration. | Live editing in Text, a `Readme.md` per folder, and relying on version retention for history. |
| [Obsidian Publish](https://www.mintlify.com/obsidianmd/obsidian-help/publish/publish-content) | Hosted, paid publishing of selected notes. | The `publish: true` / `publish: false` property, `permalink`, and redirects from old paths via `aliases`. | Its hosting model. The point here is self-hosting. |
| [Quartz](https://quartz.jzhao.xyz/features/obsidian-compatibility) | Static site generator for vaults. Its Obsidian Flavored Markdown plugin handles wikilinks, embeds, callouts, block references, highlights, comments and Mermaid. | A unified/remark plugin pipeline and the static export idea. Its feature list is a good test checklist. | It documents no Bases support, so Bases is our own work. |
| [Remotely Save](https://cdn.jsdelivr.net/gh/remotely-save/remotely-save@master/README.md) | Obsidian plugin that syncs a vault over WebDAV, S3 and others. Free version detects conflicts and keeps the newer or larger file; merging is a paid feature. | The recommended mobile path. Point it at Nextcloud’s WebDAV. | Expecting it to merge. The app should offer the merge instead. |
| obsidian-git | Syncs a vault with a git remote. | Nothing in the MVP. A git remote served by the app is a possible later add-on. | Making git the storage layer. |
| Self-hosted LiveSync | Syncs Obsidian through CouchDB. | Nothing. | It stores notes in a database, not as files Nextcloud can see. |
| Nextcloud Text | Nextcloud’s rich markdown editor (Tiptap). Other apps can embed it with `OCA.Text.createEditor`. | Nothing for wiki pages. | It converts markdown to a rich document and writes it back, so syntax it doesn’t model can be escaped or reformatted. Custom extensions aren’t supported ([issue 5550](https://www.github.com/nextcloud/text/issues/5550)). |

The Text round-trip risk is the reason for a source editor. It’s worth a ten-minute test: open a note with wikilinks, a callout and a directive in Text, save, and diff the file.

## Storage: pages and attachments in Nextcloud Files

A wiki is any folder in Files that the user registers with the app, and its contents are an ordinary Obsidian vault. The app stores nothing inside the vault that Obsidian doesn’t already understand.

```
Team Wiki/                     <- registered as a wiki; open this folder in Obsidian
  Home.md                      <- wiki home page (configurable)
  Engineering/
    Engineering.md             <- folder note: the page for the folder itself
    Onboarding.md
    Release process.md
  Projects/
    Projects.md
    Projects.base              <- Obsidian Bases file
  attachments/                 <- images, PDFs, other files
  .obsidian/                   <- Obsidian's settings; read, never written
```

Decisions:

- **Page = one `.md` file. Hierarchy = folders.** For the page that represents a folder, use the folder-note convention `Engineering/Engineering.md` (what the Folder Notes plugin does by default), configurable per wiki. Avoid a fixed `Readme.md`, which shows up as dozens of identical names in Obsidian.
- **Titles** come from the `title` property if present, otherwise the file name. The file name stays the link target, because that is what Obsidian resolves.
- **Attachments** go where Obsidian puts them. The app reads `attachmentFolderPath` and the link format from `.obsidian/app.json`, and defaults to `attachments/` when the wiki is created in the web UI.
- **Link resolution** copies Obsidian: a wikilink matches the shortest unique path, then falls back to the closest match. The app keeps a name-to-file index so this is a lookup, not a folder scan.
- **Page identity** is the Nextcloud file ID, which survives renames inside Files. Some sync tools rename by deleting and re-uploading, so the app also links a new file to a just-deleted one when the content hash matches within a few minutes. An optional `uid` property overrides both, but is never required.
- **App data stays outside the vault**: revisions, drafts, the metadata index and settings live in the database and in the app’s own storage (IAppData). Obsidian and the sync tools never see them, and nothing can conflict with them.
- **Ignored paths**: `.obsidian/`, `.trash/`, and anything matching the wiki’s ignore list are never indexed or published.

One trade-off to accept: anyone with Files access to the folder sees the working copy, including unpublished changes. That fits a team wiki where editors are trusted. Readers who should only see published pages get access through the wiki UI or a share, not through the raw folder.

## Versioning: an app-owned revision store

Use an append-only revision store owned by the app, keep Nextcloud versions switched on underneath it, and don’t use git as storage.

| Option | Strengths | Weaknesses | Verdict |
| --- | --- | --- | --- |
| Nextcloud versions | Free. Captures every write, including from Obsidian via sync. Visible in the Files sidebar. Named versions are never deleted. | Thinned automatically (hourly for a day, daily for 30 days, weekly after), capped at 50% of free space ([admin manual](https://docs.nextcloud.com/server/stable/admin_manual/configuration_files/file_versioning.html)). Per file only, no renames, no link between a page and its attachments. Team folders use a different backend. | Safety net only. |
| Git repo per wiki | Full history, atomic multi-file commits, rename tracking, works with obsidian-git. | Needs a local working tree, which S3 or external storage can’t give. Duplicates every file. Shelling out to git from PHP is fragile on shared hosting. | Not as storage. Maybe a git export later. |
| App-owned revisions | Permanent, page-level, knows authors and sources, can pin published revisions, can record which attachment versions a page used. Works on any storage. | We build it: listener, coalescing, retention, diff UI. | **Recommended.** |

**How it works:**

1. A listener on Nextcloud’s file events (`NodeWrittenEvent`, `NodeRenamedEvent`, `NodeDeletedEvent`) catches every change in a registered wiki, whether it came from the web editor, Files, WebDAV or the desktop client.
2. The new content is hashed (SHA-256) and stored once in app data as a compressed blob. Identical content is never stored twice.
3. A revision row records page, parent revision, blob hash, author, source (web, sync, import), time, optional message, and the attachment manifest (below).
4. **Coalescing**: Obsidian saves every couple of seconds. Consecutive writes from the same user and source within a window (10 minutes by default) update the latest unpinned revision instead of adding new ones. Saves from the web editor and publishes always start a new revision.
5. **Retention**: pinned revisions (published, or named by a user) are kept forever. Coalesced history can be thinned after a configurable age, like Nextcloud does, but per page and under the app’s control.

**Attachments** are versioned the same way: each changed file gets a blob and a revision row. On publish, the app resolves every attachment the page links or embeds and stores their blob hashes as the revision’s **attachment manifest**. The published page then serves exactly those bytes, even if someone later replaces `diagram.png` in the vault. Unreferenced attachments still get history, but a size limit per file (say 50 MB) keeps video out of the blob store; above it, the app falls back to Nextcloud versions.

**Suggested tables:**

| Table | Key columns |
| --- | --- |
| `wiki_wikis` | id, owner, root file ID, settings (JSON), public slug, public on/off |
| `wiki_pages` | id, wiki ID, file ID, path, title, uid, head revision ID, published revision ID, deleted at |
| `wiki_revisions` | id, page ID, parent ID, blob hash, author, source, message, created at, pinned, attachment manifest (JSON) |
| `wiki_drafts` | user, page ID, base revision ID, content, updated at |
| `wiki_index` | page ID, frontmatter (JSON), tags, outgoing links, headings, block IDs |

## Draft and published workflow

The vault file is the shared draft, and “published” is a pointer to one revision. That way Obsidian never has to know about the workflow, and the web app still gives Confluence’s read-then-edit experience.

Each page has three layers:

| Layer | Where it lives | Who sees it |
| --- | --- | --- |
| Published | A pinned revision in the revision store | Readers in the wiki UI, public visitors, Bases on public pages |
| Working copy | The `.md` file in the vault | Editors in the web app, Obsidian, anyone with Files access |
| Personal edit session | `wiki_drafts`, one row per user and page | Only that user, in the web editor |

**In the web app:**

1. Opening a page shows the published version, with a bar such as “Published 3 days ago by Tom. 2 unpublished changes.” Editors can switch to the working copy or a diff.
2. **Edit** opens the source editor with a live preview. Typing autosaves to the personal edit session every few seconds, so a closed tab loses nothing and no half-written text lands in the vault.
3. **Save** writes the session to the vault file, checking the file’s ETag against the revision the session started from. If Obsidian changed the file meanwhile, the editor shows a three-way merge (base, theirs, yours) instead of overwriting.
4. **Publish** saves if needed, then pins the resulting revision with its attachment manifest. An optional message becomes the change note.
5. **History** lists revisions with author, source and diff, with Restore (writes an old revision back as a new one) and Publish this version.

**From Obsidian:** edits land in the working copy and show up in the web app as unpublished changes. Publishing from Obsidian comes in a later phase via a small companion plugin that calls the app’s API (“Publish this note”, “Show status”). Until then, publishing happens in the web UI.

**Alternatives considered:**

- *Published file in the vault, drafts in a hidden sidecar folder.* Obsidian would only see published text, but editing in Obsidian would then bypass the workflow, and the sidecar folder has to sync and can conflict. Rejected.
- *Auto-publish every save.* Simplest for a solo wiki, but loses the draft/preview split you asked for. Offer it as a per-wiki setting for personal wikis instead.

**Page status** shown everywhere (tree, search, Bases): Published, Published with changes, Draft only (never published), Deleted with a published version (still public until unpublished).

## Obsidian compatibility

The rule is simple: the app reads Obsidian syntax and renders it, but never rewrites a file except where the user typed the change. Everything below is rendered from the original text.

| Feature | Syntax | Handling |
| --- | --- | --- |
| Wikilinks | `[[Page]]`, `[[Page\|label]]`, `[[Page#Heading]]`, `[[Page#^block]]` | Resolved through the name index. Missing targets render as “create page” links for editors and plain text for readers. |
| Embeds | `![[Page]]`, `![[Page#Heading]]`, `![[image.png\|300]]`, PDFs, audio, video | Notes are transcluded (with a depth limit to stop loops). Media rendered inline with the size hint. |
| Markdown links | `[text](Some%20Page.md)` | Resolved the same way, since Obsidian can be set to write these. |
| Properties | YAML frontmatter | Parsed on the server into the index. Shown as a properties panel. Never reformatted. |
| Tags | `#tag`, `#nested/tag`, `tags:` property | Indexed for tag pages and Bases. |
| Callouts | `> [!note] Title`, `> [!tip]-` (collapsed) | Rendered with Obsidian’s callout types and icons. |
| Other | `==highlight==`, `%%comment%%`, footnotes, task lists, math, Mermaid | Comments are stripped from rendered output and never published. |
| Bases | `.base` YAML files, and `base` code blocks inside notes | See below. |
| Custom directives | Plugin-defined (see open questions) | Through a renderer plugin interface. Unknown ones render as a labeled code block. |

**Custom directive plugins.** Obsidian plugins usually register a code-block processor (a fenced block with a language name), and remark-directive style `:::name{attrs}` blocks are the other common pattern. The renderer exposes one registration call for both: a plugin names its code-block language or directive name and returns HTML (or a Vue component for interactive ones). Your existing plugins can be ported by moving their render function into this interface. Plugins declare whether they are safe for public pages, since some may need live data.

**Bases.** A `.base` file is YAML with `filters`, `formulas`, `properties`, `views` and `summaries` ([syntax](https://obsidian.md/help/bases/syntax)). Filters and formulas are expressions over `note.*`, `file.*` and `formula.*` (`file.inFolder("Projects")`, `status != "done"`, `now() - "1 week"`), and `this` means the note that embeds the base.

- The server keeps `wiki_index` up to date with every page’s frontmatter, tags, links and file metadata (size, created, modified, folder).
- The client fetches the index for the base’s scope and evaluates filters, formulas, sorting, grouping and summaries in TypeScript. That keeps one expression engine, shared with the editor preview and static export.
- Implement the expression language as a small parser plus a function library, covering the documented functions in stages. Unsupported functions show an inline “not supported yet” cell rather than failing the view.
- Ship the table view first, then cards and list. Plugin view types render as “open in Obsidian”.
- On public pages, a base only sees published pages and their published frontmatter, so it can’t reveal draft properties or unpublished titles.

## Sync with Obsidian and conflict handling

The app doesn’t need its own sync protocol, because the vault is already a Nextcloud folder. Its job is to behave well when files change underneath it.

| Device | Recommended path | Notes |
| --- | --- | --- |
| Mac | Nextcloud desktop client syncs the wiki folder; Obsidian opens the local copy. | Most reliable. Edits reach the server within seconds, and the app’s file listener sees them like any other write. |
| iPhone, iPad, Android | Remotely Save (or a similar WebDAV plugin) pointed at the folder’s WebDAV URL, with an app password. | Sync is periodic. The free version keeps the newer or larger file on conflict, so the app’s merge view matters here. |
| Later | A companion Obsidian plugin: page status, publish, and optionally sync through the app’s API. | Only worth building once the core works. |
| Not recommended | git remote, CouchDB-based sync | Covered in prior art. |

**Conflict handling in the app:**

- **Web editor vs Obsidian**: the ETag check on Save and the three-way merge described in the workflow section. The revision store has the base text, so a real three-way merge is always possible.
- **Conflict copies from the desktop client** (files with “conflicted copy” in the name): detected by name pattern, kept out of the page tree and search, and shown as a banner on the original page with a merge view and a “keep mine / keep theirs / merge” choice. Resolving deletes the copy.
- **Delete then re-upload** (some sync tools rename this way): linked back to the same page by content hash within a short window, so history and published state aren’t lost.
- **Bursts of writes** from autosave: coalesced into one revision, as described in versioning.
- **`.obsidian/` changes**: ignored by the indexer, except re-reading attachment and link settings from `app.json`.

Setup tip worth putting in the app’s onboarding: exclude `.obsidian/workspace*.json` from sync on every device, since those files change on every open and cause needless conflicts.

## Rendering pipeline

Render in TypeScript with one shared package, and let the server do only the parts that need every file: indexing, link resolution data and the Bases index.

**The renderer package** (`@wiki/render`, used by the editor preview, the reader, public pages and static export):

- unified + remark-parse, remark-gfm, remark-frontmatter, remark-math, remark-directive.
- Own remark plugins for wikilinks, embeds, block IDs, callouts, highlights and `%%comments%%`. Quartz’s Obsidian plugin is a good reference for edge cases.
- A resolver passed in from outside (“what does `[[Onboarding]]` point to, and is it published?”), so the same code works logged in, on public pages and offline in export.
- The directive plugin interface and the Bases engine.
- rehype-sanitize (or DOMPurify) last, with an allowlist, since vault notes can contain raw HTML.

**Why not render in PHP?** A PHP renderer (league/commonmark with custom extensions) would be a second implementation of every Obsidian rule, and the preview would drift from the published page. Bases expressions and interactive directives need JavaScript anyway.

**Public pages without depending on JavaScript.** On Publish, the editor already has the rendered HTML from its preview. It sends that HTML along, the server sanitizes it again with an allowlist (HTMLPurifier) and stores it with the published revision. Public pages serve that cached HTML directly, which is fast, works without JavaScript and is indexable. Pages published without a browser (later, from the companion plugin) get their HTML on the next editor view, and until then the public page renders in the browser from the published markdown.

**Fallback if that proves fiddly:** Nextcloud’s AppAPI lets an app run a separate container (an ExApp) in any language, which could run the Node renderer on the server. It’s heavier to install, so keep it as plan B.

**Editor:** CodeMirror 6 with markdown highlighting, wikilink autocomplete from the name index, paste-to-upload images into the attachments folder, and the preview pane updating as you type.

## Public read-only publishing

Serve public pages from published revisions only, gated by a wiki-level switch plus the `publish` property in each page’s published frontmatter. Add Nextcloud share links for private sharing and a static export for hosting elsewhere.

| Mode | What it is | Use it for | Phase |
| --- | --- | --- | --- |
| Public site | App routes such as `/apps/wiki/s/<wiki-slug>/<page-path>`, open to anonymous visitors. Pretty URLs, sitemap, optional search indexing. | A public docs site or knowledge base. | MVP |
| Share link | A Nextcloud share token on a wiki or a folder, with password and expiry handled by Nextcloud’s share manager and admin policies. | Sending a section to a few people. | v0.2 |
| Static export | Writes a folder of HTML, CSS and assets (or a zip) into Files, using the same renderer. | Hosting on GitHub Pages, Netlify or a plain web server. | v0.3 |

**Which pages are public:**

- The wiki’s public switch must be on. Then a page is public when its **published** revision has `publish: true`, or when the wiki default is “everything” and the page doesn’t say `publish: false`. This mirrors [Obsidian Publish](https://www.mintlify.com/obsidianmd/obsidian-help/publish/publish-content).
- Folder rules (“publish everything under `Handbook/`”) can be set in the wiki settings. A page’s own property always wins.
- Because the flag is read from the published revision, typing `publish: true` in Obsidian does nothing until someone publishes. Nothing goes public by accident from a sync.
- `permalink` sets the URL; `aliases` with old paths create redirects, again following Obsidian Publish.

**Leak prevention** (worth tests from day one):

- Links to non-public pages render as plain text, without the target’s title.
- Embeds of non-public pages render a neutral placeholder.
- Attachments are served only if they’re in a public page’s attachment manifest, by blob hash, so unpublished files in `attachments/` stay private.
- Bases on public pages query only public pages’ published properties.
- `%%comments%%` and properties marked private in wiki settings are stripped.
- Public routes are read-only, rate limited and never accept a draft or revision ID from the URL.

On the Nextcloud side, public routes are controller methods marked as public pages (no login, no CSRF check), the same mechanism Collectives and Files sharing use.

## App architecture on Nextcloud

The vault folder is the hub, and the app adds history and publishing around it.

```mermaid
flowchart LR
  mac["Obsidian on Mac<br/>via desktop client"]
  mobile["Obsidian mobile<br/>via Remotely Save (WebDAV)"]
  web["Wiki web UI<br/>reader, editor, preview<br/>shared TS renderer"]
  visitor["Public visitor<br/>anonymous, read-only"]
  subgraph nc["Nextcloud server"]
    files["Files (WebDAV)<br/>vault folder<br/>Nextcloud versions on"]
    app["Wiki app (PHP)<br/>file event listener<br/>revision store, indexer<br/>OCS API, public routes"]
    db[("Database<br/>pages, revisions, drafts<br/>metadata index")]
    blobs[("App data<br/>content-addressed blobs<br/>cached public HTML")]
  end
  mac <--> files
  mobile <--> files
  files <-- "events, saves" --> app
  web <--> app
  visitor --> app
  app <--> db
  app <--> blobs
```

Every client writes to the same vault folder; the app listens to those writes, keeps history and the index in its own storage, and serves readers and the public from pinned revisions.

- **Backend (PHP):** a standard Nextcloud app with a file event listener, the revision store, the indexer and link resolver, an OCS API for the web UI, and public controller routes. Background jobs handle re-indexing and retention.
- **Frontend (Vue + TypeScript):** the reader, the CodeMirror editor with preview, history and diff views, and settings. It shares the renderer package with public pages and export.
- **Integrations:** a Files sidebar tab or action (“Open in wiki”), a unified search provider, and later a dashboard widget for recent changes.
- **Nothing extra to install:** no git binary, no Node on the server, no separate container. AppAPI stays a fallback for server-side rendering.

## Plugins and the app store

**Today.** An admin installs a plugin with `occ nextwiki:plugin:install`. NextWiki keeps a copy of the plugin in its app data, serves it with an integrity hash and loads it only on the wiki page. The page allows no `eval`, so a plugin can't run code it builds at runtime (see [plugins.md](plugins.md)).

**What the app store's rules mean for this.** Nothing in the [store rules](https://docs.nextcloud.com/server/stable/developer_manual/app_publishing_maintenance/publishing.html) forbids an app that loads scripts its admin installed. Four rules touch it:

- Apps may use only the public Nextcloud API. A plugin app that also calls NextWiki's own PHP classes depends on NextWiki, which the rules don't cover. Integrating through an event that NextWiki defines keeps that dependency small.
- Apps must clean up after themselves when uninstalled. NextWiki doesn't yet: its tables and app data, including installed plugins, stay behind. That needs an uninstall repair step before the store, and a choice about whether uninstalling should also delete page history.
- Apps must say clearly what they do, including through updates. A plugin that changes what pages show should say so in its own listing.
- Nextcloud's integrity check covers only the app's own folder. Plugins in app data don't affect it, but nothing may ever write into the app folder.

**Ways to manage plugins.**

| Way | Good for | Cost |
| :--- | :--- | :--- |
| Files installed with occ (today) | Development, and private plugins on one server | Admin only, by hand. No updates or signing. |
| Each plugin as its own Nextcloud app, such as `nextwiki_planb` | Plugins for other people, including Plan B Extensions | A small PHP app around the script. Nextcloud can't declare that one app needs another, so the plugin app must cope with NextWiki being missing or disabled. |
| Built into NextWiki | Features nearly every wiki needs | Ties the feature to NextWiki's releases |

**Recommendation.** Ship plugins for other people as their own Nextcloud apps, and keep occ for development and private plugins. A plugin app would listen for an event that NextWiki dispatches when it builds the wiki page, such as `RegisterPluginsEvent`, and name a script in its own app folder. NextWiki then loads that script the same way it loads occ plugins, with an integrity hash. Admins install, update and disable plugin apps on the Apps page, the store signs them, and Nextcloud's integrity check covers their files. Each plugin keeps its own release schedule. Nothing is built for this yet.

**Users' own directives.** Users are meant to be able to add custom directives of their own. In Obsidian, Plan B runs a directives file as JavaScript. The wiki can't, because the page allows no `eval`, so custom directive scripts are left out of the wiki for now. Two ways to add them later without `eval`:

- Declarative directives: a file in the wiki that maps a directive name to a Markdown or HTML template, with attribute placeholders and expressions checked by Plan B's expression evaluator.
- Directives shipped as code in a plugin app, reviewed and signed like any other app.

## Implementation notes (MVP)

Where the MVP differs from the design above:

- Public pages render in the visitor's browser with the shared renderer. Caching sanitized HTML on the server at publish time is deferred until search indexing matters.
- Attachment manifests are built at publish time already (planned for v0.2), because public pages need them to serve attachments safely.
- The server reads a flat subset of YAML frontmatter itself instead of bundling a YAML library; the browser parses full YAML.
- One owner per wiki. Sharing a wiki with other users is a follow-up.

## MVP scope and roadmap

The MVP proves the core loop: edit in Obsidian or the web, see it as a draft, publish, and read it publicly, with history you can trust.

**MVP (v0.1):**

1. Register a folder as a wiki; index its pages (frontmatter, tags, links, headings, block IDs); read link and attachment settings from `.obsidian/app.json`.
2. Reader: page tree, rendered published view with wikilinks, note and image embeds, callouts, properties panel, tags and backlinks.
3. Editor: CodeMirror source editor with live preview, private autosave, Save with ETag check and a simple merge view, Publish with a message.
4. Revision store: file event listener, blobs, coalescing, history with diff, Restore and Publish this version.
5. Public site: wiki switch, `publish` property, public routes serving cached HTML, the leak-prevention rules and their tests.
6. Bases: table view with filters, sorting and the most common functions; read-only.

**Out of the MVP on purpose:** real-time co-editing, comments, per-page permissions, kanban and plugin views, static export, the companion Obsidian plugin, git anything.

**v0.2:** attachment manifests on publish, conflict-copy banner and merge, share links with passwords, directive plugin interface with your first ported plugins, Bases cards and list views, Nextcloud unified search provider.

**v0.3:** static export, companion Obsidian plugin (status and publish from Obsidian), permalinks and redirects, retention settings for coalesced history, auto-publish mode for personal wikis.

## Open questions for Tom

Each answer below changes the design, so they’re worth settling before code. My default is in brackets.

1. **Who uses it?** Just you, a small trusted team, or people with different rights per section? \[Small trusted team; no per-page permissions in the MVP.\]
2. **Should Obsidian see drafts?** The design assumes Obsidian edits the working copy. If some people should only ever see published text in Obsidian, that needs a separate read-only export folder. \[Obsidian edits drafts.\]
3. **What syntax do your directive plugins use?** Fenced code blocks with a language name, `:::name` container directives, inline `:name[...]`, or something else? Are they your own plugins, and do any need live data? \[Support code blocks and `:::` directives.\]
4. **Which Bases views do you rely on?** Table only, or cards, list, map, or plugin views? \[Table first.\]
5. **Do you edit on mobile?** If yes, Remotely Save becomes part of the tested setup. \[Yes, test with Remotely Save.\]
6. **What should the public site look like?** Inside your Nextcloud’s domain, or a separate domain? Should search engines index it? Is a static export to host elsewhere more useful than a live public site? \[Live public site first, static export later.\]
7. **Which Nextcloud setup?** Version, regular user folders or Team folders, and local disk or S3 storage? \[Nextcloud 33+, user folders, any storage.\]
8. **How big are your attachments?** Mostly images, or large PDFs and video? This sets the blob size limit. \[50 MB limit, larger files rely on Nextcloud versions.\]
9. **Folder notes:** `Engineering/Engineering.md`, `Engineering.md` beside the folder, or `index.md`? \[Same name inside the folder.\]
