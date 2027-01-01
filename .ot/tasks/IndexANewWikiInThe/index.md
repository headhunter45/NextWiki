---
id: 8b86d59b-4442-4913-becc-c05ceffa6dd2
title: Index a new wiki in the background
type: feature
status: completed
size: medium
created_at: 2026-12-30T14:37:50.407525+00:00
updated_at: 2027-01-01T03:31:26.638009+00:00
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - feature
---

# Index a new wiki in the background

## Overview
Creating a wiki from a large folder keeps the Add wiki button busy with "Indexing pages…" until every page is indexed, so you have to stay on that page. Create the wiki right away and run the first index as a Nextcloud background job, showing its progress in the wiki until it is done.

## Notes

- Today `POST /api/wikis` (ApiController::createWiki) calls `IndexService::reindex()` before it answers, and HomeView keeps its button busy until then.
- Create the wiki, answer at once, and queue a `QueuedJob` (OCP\BackgroundJob\IJobList) that runs `reindex()` for it. Pages the file listener sees in the meantime are indexed as usual.
- Store the index state on the wiki (for example indexing, pages done, pages found), so the wiki can show "Indexing… 120 of 900 pages" and refresh its page list until it finishes. Handle a job that fails or a server where cron runs rarely: say so in the wiki and offer to index again.
- Background jobs only run as often as the server's cron. With AJAX cron, they run when someone loads a page, which can be slow for a large folder, so consider starting the first batch at once and queueing the rest.
- `occ nextwiki:import` can keep indexing in the foreground.

## Comments

### Comment by Tom Hicks <headhunter3@gmail.com> on 2027-01-01T03:31:26.637969+00:00
<!-- comment-id: 116dd041-ac57-4c1b-939e-7a67b23e78ff -->

Built: a new wiki is created at once and its pages are read 100 at a time, in a background job and while the wiki is open, with progress shown in the wiki. Reindex in the wiki settings works the same way; occ nextwiki:import still reads everything at once.
