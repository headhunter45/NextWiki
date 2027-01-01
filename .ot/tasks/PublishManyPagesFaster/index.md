---
id: a5853608-dee8-40c1-b7cf-cd93912ae124
title: Publish many pages faster
type: task
status: completed
size: medium
created_at: 2026-12-30T14:47:04.261458+00:00
updated_at: 2027-01-01T01:08:54.595464+00:00
parent: 2b3bbd04-8150-4cac-85f9-bcbcd0545e8e
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
---

# Publish many pages faster

## Overview

Publishing 120 pages from Changes to publish takes a long time. Cut the work the server repeats for every page, and the reload of the whole list afterwards.

## Notes

What the server does today, from lib/Service/PublishService.php:

- `publishMany()` calls `publish()` once per page, and each call writes the revision pin and the page row separately, with no shared transaction.
- For every page, `buildManifest()` builds a new LinkResolver from the list of every file in the wiki and looks up the wiki folder again. For each attachment a page uses, it reads the whole file and stores it in the blob store, even when the same file was already stored for an earlier page in the same batch.
- After publishing, the browser reloads the full list of pending changes and the full page list.

Ideas:

- Build the LinkResolver and the folder once per batch, and reuse attachment hashes within the batch (and skip files whose size and modified time match the stored blob).
- Wrap the batch in one database transaction.
- Return only what the browser needs, and let it remove the published rows instead of reloading thousands.
- For very large batches, publish in chunks with progress, or as a background job.
- Measure first with a test wiki: time per page with and without attachments.
