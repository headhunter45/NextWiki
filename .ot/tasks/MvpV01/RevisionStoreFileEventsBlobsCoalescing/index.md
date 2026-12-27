---
id: ca55a924-98f6-4535-83d8-6f32c8a4f883
title: Revision store: file events, blobs, coalescing, history
type: feature
status: in_progress
size: large
created_at: 2026-12-27T00:16:55.409113+00:00
updated_at: 2026-12-27T20:46:55.618934+00:00
parent: d1219346-1889-46a0-855c-5c2a8188072b
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Revision store: file events, blobs, coalescing, history

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
Listen to NodeWritten/Renamed/Deleted events, store sha256 blobs in IAppData, coalesce bursts, history view with diff, restore and publish-this-version. Relink delete-then-reupload by hash.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:32:35.654000+00:00
<!-- comment-id: e45f8444-706c-4ad2-b182-1cb768aaac75 -->

Done on feat/backend-core: FileEventListener (created/written/renamed/deleted), BlobStore in app data (sha256, gzip), RevisionService with 10-minute coalescing for sync writes, history/restore/publish API. Delete-then-reupload relinks by content hash within 10 minutes. History UI and diff come with the web UI branch.
