---
id: 05d011f1-82a6-4bff-9941-ae2e3dd8b90c
title: Publish large batches in the background
type: feature
status: triage
size: medium
created_at: 2027-01-01T01:43:33.805288+00:00
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - feature
---

# Publish large batches in the background

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
Publishing thousands of changes at once runs in one web request, so it depends on PHP and proxy time limits, and the page gives no sign of progress. Run large publishes as a Nextcloud background job, and keep the person informed on Changes to publish until it finishes.

## What Tom asked for (2027-01-01)

After publishing 3542 changes from the folder view, Tom asked that the person is never left guessing:

- Either Changes to publish shows a progress bar or status that tells them to wait on that page, or the page ends in the same state a small publish ends in.
- Pages that are being published show as publishing, or are left out of Changes to publish. Elsewhere in the wiki they can show as they are.

## Notes

- Today `POST /api/wikis/{id}/publish` (ApiController::publishMany) calls `PublishService::publishMany()` and answers when every page is done. Pages are written 100 to a transaction, so a request that PHP stops partway leaves whole groups published and none half done.
- Small batches can stay in the request. Above a threshold (for example a few hundred pages), record a publish job and answer at once with its id.
- Store the job: wiki, user, message, page ids, pages done, state (queued, running, done, failed), error. Changes to publish polls it and shows "Publishing… 1200 of 3542" with a progress bar. When it finishes, the page goes to where a small publish ends: published rows gone, the rest still listed, a success or error message.
- While a job runs, its pages are marked publishing: either shown greyed with a "Publishing" label and no checkbox, or left out of the list. A second publish must skip pages already in a running job.
- Run it as a `QueuedJob` (OCP\BackgroundJob\IJobList), in chunks, updating progress after each chunk. Background jobs run only as often as cron; with AJAX cron, consider doing the first chunk in the request and queueing the rest, like the background indexing task.
- If the job fails, keep the finished chunks published, show what failed, and offer to publish the rest again.
- Leaving the page and coming back shows the running job's progress again.
