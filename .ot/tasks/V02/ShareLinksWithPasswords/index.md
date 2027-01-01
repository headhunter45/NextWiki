---
id: e346f7d2-ee80-40a3-b411-9a0e67502bb3
title: Share links with passwords
type: feature
status: completed
size: medium
created_at: 2026-12-27T00:16:57.002592+00:00
updated_at: 2027-01-01T20:05:11.074948+00:00
parent: 0faaa4d4-576e-4f4d-86b2-1617fb36609f
author:
  name: Claude
  email: noreply@anthropic.com
tags:
  - feature
---

# Share links with passwords

## Overview
Private read-only links to the published pages of a wiki or folder, with optional password and expiry.

Built with the app's own tokens (kept in app config) rather than Nextcloud link shares: a Nextcloud link share on the wiki folder would also hand out the raw files, including working copies that aren't published.
