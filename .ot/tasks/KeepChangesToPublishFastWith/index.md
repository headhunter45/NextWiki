---
id: b8821d23-e858-4eef-b75c-b8aca1243161
title: Keep Changes to publish fast with thousands of changes
type: task
status: completed
size: medium
created_at: 2026-12-30T14:47:04.047906+00:00
updated_at: 2027-01-01T01:08:54.374077+00:00
parent: 2b3bbd04-8150-4cac-85f9-bcbcd0545e8e
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
---

# Keep Changes to publish fast with thousands of changes

## Overview

With about 4000 pending changes, ticking a box, scrolling or typing in the What changed box hangs for seconds, because every keystroke or tick redraws every row. Make the list stay responsive at that size.

## Notes

- src/views/ChangesView.vue draws every row at once as an NcCheckboxRadioSwitch, inside one component. Each row reads the reactive `selected` Set, and the message field's `v-model` lives in the same component, so a keystroke or a tick redraws all rows.
- Steps, cheapest first:
  - Move the What changed field and the Publish button into a small component of their own, so typing redraws only them.
  - Draw each row as its own component, or use `v-memo` keyed on whether it is selected, so a tick redraws one row.
  - Use a plain native checkbox per row instead of NcCheckboxRadioSwitch, which is heavy at this count.
  - Draw only the rows in view (virtual scrolling) once a group has more than a few hundred rows.
- Check with a test wiki of about 4000 pending changes: typing and ticking should not stall.
