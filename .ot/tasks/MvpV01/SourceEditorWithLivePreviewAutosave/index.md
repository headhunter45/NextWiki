---
id: a1b17e3f-9ef8-4bf9-8df9-66c423a21356
title: Source editor with live preview, autosave, save and publish
type: feature
status: completed
size: large
created_at: 2026-12-27T00:16:55.586573+00:00
updated_at: 2026-12-27T00:50:42.601069+00:00
parent: d1219346-1889-46a0-855c-5c2a8188072b
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Source editor with live preview, autosave, save and publish

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
CodeMirror 6 with preview pane, wikilink autocomplete, paste-to-upload, private autosave to wiki_drafts, Save with ETag check and simple merge, Publish with message.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:50:42.601038+00:00
<!-- comment-id: 73dc7a27-4386-4c72-8b2a-a62b5445b0cf -->

Done on feat/web-ui: CodeMirror 6 editor with live preview, [[ autocomplete, paste/drop upload into the Obsidian attachment folder, private autosave every 2 s, Save with etag check and a three-way merge (node-diff3) on conflict, Save and publish with a message, resume-or-discard prompt for old drafts.
