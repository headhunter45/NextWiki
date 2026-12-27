---
id: 75b4c756-659f-494f-909b-7d89b3c908bd
title: Attachment manifests on publish
type: feature
status: completed
size: medium
created_at: 2026-12-27T00:16:56.650469+00:00
updated_at: 2026-12-27T00:54:03.105437+00:00
parent: 0faaa4d4-576e-4f4d-86b2-1617fb36609f
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Attachment manifests on publish

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
Pin exact attachment blobs per published revision and serve those to readers.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:54:03.105407+00:00
<!-- comment-id: 1bf8ecf8-a2f0-42e3-a17e-012f5a5c9351 -->

Pulled forward into the MVP: PublishService builds the manifest (each linked or embedded non-markdown file up to 50 MB, by sha256) and the public site serves attachments only from it.
