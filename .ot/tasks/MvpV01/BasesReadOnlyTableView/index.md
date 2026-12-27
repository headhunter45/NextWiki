---
id: b0285d67-5710-489e-a193-c5a210f0f95c
title: Bases: read-only table view
type: feature
status: completed
size: medium
created_at: 2026-12-27T00:16:55.940597+00:00
updated_at: 2026-12-27T00:50:42.967878+00:00
parent: d1219346-1889-46a0-855c-5c2a8188072b
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Bases: read-only table view

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
Parse .base YAML, evaluate filters, formulas, sorting and summaries over the index in TypeScript; table view first; unsupported functions shown inline.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:41:48.894290+00:00
<!-- comment-id: 3034e2c4-732e-491b-9c54-1be55bedc700 -->

Engine done on feat/renderer: expression parser and evaluator (note/file/formula/this, durations, common functions and methods), filters with and/or/not, formulas, sort, groupBy, limit and built-in summaries. 11 tests. The table view component comes with the web UI branch.

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:50:42.967848+00:00
<!-- comment-id: cc6a89c9-545c-4602-94fd-95ea310147c6 -->

Table view done on feat/web-ui (BaseView): view picker, groups, summaries footer, link cells, checkbox cells, per-cell errors and a problems list. Other view types fall back to a table with a note.
