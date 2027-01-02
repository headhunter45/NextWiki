---
id: b822c650-1d1f-4330-9080-2885f18b2f59
title: Obsidian can edit setting
type: feature
status: completed
size: small
created_at: 2026-12-27T20:47:01.708099+00:00
updated_at: 2027-01-02T05:49:48.545340+00:00
parent: 0d5f793f-d5de-40c8-89b2-f4e45826477a
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Obsidian can edit setting

## Overview
Make Obsidian edits of the working copy the supported path, with conflict handling.

Triage (Jan 2): most of this already holds. The vault file is the working copy, so Obsidian edits show in the wiki as unpublished changes. Saves from the web that race an Obsidian edit get a three-way merge, and the desktop client's conflicted copies get the banner and merge view from 0.2. What's left: document Obsidian editing as supported, and show in the wiki when a page changed outside the web editor (source "sync"), so editors know where an unpublished change came from.
