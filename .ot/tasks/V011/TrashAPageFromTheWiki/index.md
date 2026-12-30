---
id: 81d30e3a-94b2-498a-93f0-3e1d07f7774a
title: Trash a page from the wiki
type: feature
status: completed
size: small
created_at: 2026-12-30T12:43:27.763390+00:00
updated_at: 2026-12-30T12:51:51.653963+00:00
parent: 2b3bbd04-8150-4cac-85f9-bcbcd0545e8e
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
tags:
  - feature
---

# Trash a page from the wiki

## Overview
Add a delete action for a page in the wiki. It moves the page's file to the Nextcloud trash, so it can be restored there. Readers keep seeing the published page until the next publish removes it, as for a file deleted in Files.

## Notes

- Ask for confirmation, naming the page, and say that readers keep seeing it until the next publish.
- Only for people who can edit the wiki.
- The index already marks a page deleted when its file goes away (lib/Service/IndexService.php), and published pages stay reachable after their file is deleted (lib/Service/PageService.php). So the new part is the action itself and moving the file to the trash through Nextcloud's file API.
- Also discard any personal drafts of that page.
