---
id: 6cc0a76a-0aea-4e0e-97a6-30581e3c5fa9
title: Register a folder as a wiki and index its pages
type: feature
status: in_progress
size: medium
created_at: 2026-12-27T00:16:54.877217+00:00
updated_at: 2026-12-27T20:46:55.385534+00:00
parent: d1219346-1889-46a0-855c-5c2a8188072b
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Register a folder as a wiki and index its pages

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
Index frontmatter, tags, links, headings and block IDs into wiki_index; read attachment and link settings from .obsidian/app.json; name index for Obsidian-style link resolution.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:32:35.475261+00:00
<!-- comment-id: 6d1c2327-4368-4952-88f6-e4e0e65f14a8 -->

Done on feat/backend-core: wikis table, registration API, IndexService walks the folder, frontmatter/tags/links index, Obsidian-style LinkResolver, app.json attachment settings. Chose a small built-in frontmatter reader instead of bundling symfony/yaml, to avoid clashing with server libraries; the browser parses full YAML.
