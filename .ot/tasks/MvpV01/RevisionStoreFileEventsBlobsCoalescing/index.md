---
id: ca55a924-98f6-4535-83d8-6f32c8a4f883
title: Revision store: file events, blobs, coalescing, history
type: feature
status: planned
size: large
created_at: 2026-12-27T00:16:55.409113+00:00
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
