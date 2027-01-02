---
id: 40cb6d5b-1c81-4108-b234-52dd045d5d33
title: Obsidian plugin compatibility layer
type: feature
status: completed
size: large
created_at: 2026-12-27T20:47:00.727517+00:00
updated_at: 2027-01-02T05:59:56.180187+00:00
parent: 0d5f793f-d5de-40c8-89b2-f4e45826477a
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Obsidian plugin compatibility layer

## Overview
Stand-in for the obsidian module so community plugins run unchanged.

First slice (Jan 2): code block and post processors, components, settings tabs, Setting, Notice, Menu, Modal, setIcon, DOM helpers and read-only vault and metadata access. Plugins are wrapped at install time, so nothing is evaluated. Of Tom's plugins, JSON Inspector runs; Folder Note isn't needed (built in) and Omni Viewer can't run (it uses eval and Node modules). The rest of the API is a follow-up task.
