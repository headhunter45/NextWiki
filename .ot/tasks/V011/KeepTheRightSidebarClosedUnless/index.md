---
id: 32ea2d33-9373-4a34-b46b-f4615d712fe6
title: Keep the right sidebar closed unless the page has state
type: feature
status: completed
size: small
created_at: 2026-12-30T12:43:28.134357+00:00
updated_at: 2026-12-30T12:56:12.818608+00:00
parent: 2b3bbd04-8150-4cac-85f9-bcbcd0545e8e
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - feature
---

# Keep the right sidebar closed unless the page has state

## Overview
Open the page with the right sidebar closed by default. Open it on its own when the page's frontmatter has a state object, so the state inspector is in view where it matters. Toggling it by hand still works.

## Notes

- Today the open state is one remembered flag, `sideColumnOpen` in src/composables/layoutPrefs.ts, which defaults to open.
- Decide whether a page with state should open the sidebar even when the user closed it by hand on that page before.
