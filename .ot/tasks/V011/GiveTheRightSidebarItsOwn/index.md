---
id: 9a0650c3-dc91-429f-b2fb-d1d593904bd2
title: Give the right sidebar its own column and scrolling
type: task
status: completed
size: medium
created_at: 2026-12-30T12:43:28.498629+00:00
updated_at: 2026-12-30T12:56:13.049422+00:00
parent: 2b3bbd04-8150-4cac-85f9-bcbcd0545e8e
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
---

# Give the right sidebar its own column and scrolling

## Overview

Move the right sidebar and its toggle out of the content pane, level with the left navigation. The page content then takes the width it actually has instead of always leaving room for the sidebar, and the content, the left navigation and the right sidebar each scroll vertically on their own.


## Notes

- Today the sidebar sits inside the content pane, so the content is laid out as if it were always open and scrolls inside that frame.
- Nextcloud's own app layout has a right sidebar beside the content (NcAppSidebar); check whether it fits before building a custom column.
- Applies to reading view and the editor. Horizontal scrolling of wide tables is a separate task.
