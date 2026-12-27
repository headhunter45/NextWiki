---
id: a8deb550-890f-4235-aa52-faa16c677675
title: Shared TypeScript renderer for Obsidian-flavored markdown
type: feature
status: in_progress
size: large
created_at: 2026-12-27T00:16:55.052617+00:00
updated_at: 2026-12-27T20:46:55.843684+00:00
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
