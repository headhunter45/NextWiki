---
id: b2d9d3e9-3809-4435-b9be-5890fd9fd9e9
title: Public site from published revisions
type: feature
status: completed
size: medium
created_at: 2026-12-27T00:16:55.762732+00:00
updated_at: 2026-12-27T00:54:02.749224+00:00
parent: d1219346-1889-46a0-855c-5c2a8188072b
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Public site from published revisions

## Summary

Describe the user-facing feature or enhancement.

## Requirements

- [ ] Requirement 1
- [ ] Requirement 2

## Design / Technical Notes

Architecture decisions and technical implementation details.

## Overview
Wiki public switch, publish property read from the published revision, public routes serving cached sanitized HTML, leak-prevention tests for links, embeds, attachments and Bases.

## Comments

### Comment by Claude <noreply@anthropic.com> on 2026-12-27T00:54:02.749195+00:00
<!-- comment-id: 2486811f-fe2c-4714-926a-209f5b6ebdcf -->

Done on feat/public-site: /s/{slug}/... public site (PublicTemplateResponse), anonymous read-only JSON API with rate limits, pages served from published revisions only, attachments only from public pages' manifests by blob hash, same 404 for missing and private pages. Client publicContext limits links/embeds to public files, drops create links and non-public-safe directives. Tests: 7 PHP visibility tests, 7 JS leak tests.
