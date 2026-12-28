---
id: 32256cee-d197-4371-910a-75f0805616db
title: Publish NextWiki on the Nextcloud app store
type: task
status: triage
size: medium
created_at: 2026-12-28T02:39:54.036399+00:00
author:
  name: Tom Hicks
  email: headhunter3@gmail.com
---

# Publish NextWiki on the Nextcloud app store

## Overview

Get NextWiki into the Nextcloud app store and publish 0.1.0 there, following docs/app-store-release.md.


## Steps

See docs/app-store-release.md for the commands.

- [ ] Make an app store account and verify its email address
- [ ] Create the private key and certificate request for `nextwiki`
- [ ] Request the certificate in nextcloud/app-certificate-requests and wait for the review
- [ ] Register the app on the store with the certificate and the app id signature
- [ ] Add the `APP_PRIVATE_KEY`, `APP_PUBLIC_CRT` and `APPSTORE_TOKEN` secrets
- [ ] Add at least one screenshot to info.xml
- [ ] Add an uninstall repair step, and decide whether uninstalling deletes page history
- [ ] Release 0.1.0 with the Release workflow and check the store listing

## Acceptance Criteria

- [ ] NextWiki 0.1.0 is listed at apps.nextcloud.com/apps/nextwiki
- [ ] A Nextcloud 32 to 35 server can install it from its Apps page
- [ ] Nextcloud's integrity check passes for the installed app
- [ ] Uninstalling cleans up as the store rules require
