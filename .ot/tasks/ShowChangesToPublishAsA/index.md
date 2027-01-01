---
id: c7a3e91f-1813-439e-97c7-429334cfb01c
title: Show Changes to publish as a folder tree
type: feature
status: completed
size: medium
created_at: 2026-12-30T14:47:04.451844+00:00
updated_at: 2027-01-01T01:08:54.875344+00:00
parent: 2b3bbd04-8150-4cac-85f9-bcbcd0545e8e
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - feature
---

# Show Changes to publish as a folder tree

## Overview
Offer a tree view beside the current list: folders that expand and collapse, and a folder checkbox that selects everything inside it. Collapsed folders don't draw their pages, which also lightens long lists.

## Notes

- A switch between List (as now) and Tree.
- A folder's checkbox selects or clears everything inside it, at any depth, and shows a mixed state when only some are selected.
- Folders start collapsed when the list is long, and a collapsed folder doesn't draw its rows.
- Keep the change kind (edited, moved, deleted, never published) visible per page, for example as a badge or a filter.
- Pairs with "Keep Changes to publish fast with thousands of changes", which this view would build on.
