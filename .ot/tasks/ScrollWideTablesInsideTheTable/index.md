---
id: 2b6dfc1f-a823-456a-bd9e-69137ed7f07b
title: Scroll wide tables inside the table
type: feature
status: triage
size: small
created_at: 2026-12-30T12:43:28.849460+00:00
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - feature
---

# Scroll wide tables inside the table

## Overview
A wide table makes the whole page scroll sideways. Let the table scroll horizontally within its own box instead, in reading view, the published page and the static export.

## Notes

- A wrapper around rendered tables with `overflow-x: auto` is the likely fix; Bases tables need the same.
