# Editing a wiki in Obsidian

A NextWiki wiki is a plain Obsidian vault in Nextcloud Files, so you can open the same folder in Obsidian and edit it there. This is a supported way to work.

## How it fits the publish workflow

- **The files are the working copy.** What Obsidian saves is what editors see in the wiki. Readers keep seeing the published version until someone publishes.
- **Changes show up in the wiki** as unpublished changes. Changes to publish and the page header mark them as *outside edits*, so you can tell them from edits made in the wiki editor. The page's history lists each one.
- **Publishing happens in the web app** for now, from the page or from Changes to publish. A companion Obsidian plugin that shows status and publishes from Obsidian is planned.
- **Personal wikis** can turn on *Publish every save* in the wiki settings. Then saves from Obsidian go live at once too.

## Getting the vault onto your computer

Any way that keeps the wiki folder in sync with Nextcloud works, for example:

- the Nextcloud desktop client, syncing the wiki folder, then opening that folder as a vault in Obsidian;
- an Obsidian sync plugin that talks to Nextcloud over WebDAV.

Obsidian's own settings folder, `.obsidian`, and other hidden files and folders are ignored by the wiki. The wiki reads a few of Obsidian's settings from it, such as where attachments go and which link style to use.

## When two people edit at once

- If you save in the wiki editor after the page changed in Obsidian, the editor merges both versions and marks any lines you both changed, so you can pick what to keep.
- If the desktop client finds a conflict, it keeps the other change as `Page (conflicted copy …).md`. The wiki shows a banner on the page, with the differences and a merge view, and moves the copy to the trash once you have decided.

## Plugins

The wiki renders Obsidian markdown, Bases and its own plugins. Obsidian community plugins don't run in the wiki yet; a compatibility layer for common ones is planned. Plan B Extensions has a NextWiki build; see [plugins](plugins.md).
