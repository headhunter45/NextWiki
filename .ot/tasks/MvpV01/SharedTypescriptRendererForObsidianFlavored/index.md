---
id: a8deb550-890f-4235-aa52-faa16c677675
title: Shared TypeScript renderer for Obsidian-flavored markdown
type: feature
status: completed
size: large
created_at: 2026-12-27T00:16:55.052617+00:00
updated_at: 2026-12-27T00:41:48.709827+00:00
parent: d1219346-1889-46a0-855c-5c2a8188072b
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Shared TypeScript renderer for Obsidian-flavored markdown

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
unified/remark package: wikilinks, embeds, callouts, highlights, comments, block IDs, math, Mermaid, sanitizing. Resolver passed in so it works logged in, public and in export.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:41:48.709798+00:00
<!-- comment-id: c3f93dc4-3ded-405d-ae8c-9271914f2e7d -->

Done on feat/renderer: unified/remark pipeline in src/render with wikilinks and embeds (token pass so emphasis and tables can't break them), note transclusion with heading/block sections and a depth limit, callouts incl. foldable, highlights, tags, block ids, comments stripped, math (KaTeX), relative markdown links, GitHub-style sanitizing, and a DirectiveRegistry for code-block and ::: handlers with a publicOnly() filter. 23 tests.
