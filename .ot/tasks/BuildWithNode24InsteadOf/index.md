---
id: e99ce095-7c28-4c75-9fe9-aae835805f07
title: Build with Node 24 instead of Node 22
type: chore
status: in_progress
size: small
created_at: 2026-12-28T21:30:06.388019+00:00
updated_at: 2026-12-30T14:32:24.160371+00:00
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - chore
---

# Build with Node 24 instead of Node 22

## Overview
Move NextWiki's build, CI and docs from Node 22 to Node 24. Plan B Extensions already builds with Node 24 in CI.

## Steps

- [x] package.json: change `engines.node` from `^22.0.0` to `^24.0.0`. Node 24 ships npm 11, so widen `engines.npm` (now `^10.0.0`) to allow it.
- [x] Regenerate package-lock.json with Node 24 and npm 11, and check that `npm ci` and `npm run build` still pass.
- [x] CI: set `node-version` to 24 in every workflow. On develop that's node.yml; after PR #9 it's the Build and Test job in ci.yml and the build in release.yml, and after PR #10 the Signing check job in ci.yml too.
- [x] Docs: change "Node 22" to "Node 24" in README.md (Requirements), and in any build or install commands in docs/ and AGENTS.md, such as a `node:22` Docker image.
- [x] Add an `.nvmrc` with `24` if local builds should pick it up automatically.
- [ ] Build on the test server with the `node:24` image and confirm the app still enables.
