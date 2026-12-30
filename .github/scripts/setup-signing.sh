#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
# SPDX-License-Identifier: AGPL-3.0-or-later
# Prepares tools/build-release.sh to sign the app, when the repository has the secrets:
# writes the key and certificate to files, installs a throwaway Nextcloud for
# `occ integrity:sign-app`, and exports NEXTWIKI_SIGNING_KEY, NEXTWIKI_SIGNING_CERT and
# NEXTCLOUD_OCC to $GITHUB_ENV. Without the secrets it does nothing, so builds stay unsigned.
#
# Env: APP_PRIVATE_KEY, APP_PUBLIC_CRT (the secrets), RUNNER_TEMP, GITHUB_ENV
# Optional: NEXTCLOUD_SERVER (major version to sign with, default 32)
set -euo pipefail

: "${RUNNER_TEMP:?RUNNER_TEMP is required}" "${GITHUB_ENV:?GITHUB_ENV is required}"
if [[ -z "${APP_PRIVATE_KEY:-}" || -z "${APP_PUBLIC_CRT:-}" ]]; then
  echo "::notice::APP_PRIVATE_KEY or APP_PUBLIC_CRT is not set, so this build is not signed."
  exit 0
fi

dir="$RUNNER_TEMP/signing"
mkdir -p "$dir"
umask 077
printf '%s\n' "$APP_PRIVATE_KEY" > "$dir/nextwiki.key"
printf '%s\n' "$APP_PUBLIC_CRT" > "$dir/nextwiki.crt"

server="${NEXTCLOUD_SERVER:-32}"
archive="latest-$server.tar.bz2"
curl -fsSL -o "$dir/$archive" "https://download.nextcloud.com/server/releases/$archive"
curl -fsSL -o "$dir/$archive.sha256" "https://download.nextcloud.com/server/releases/$archive.sha256"
# The checksum file names the versioned archive, and may hold more than one line, so check
# that the downloaded archive's checksum is one of those it lists.
actual="$(sha256sum "$dir/$archive" | cut -d' ' -f1)"
if ! tr -d '\r' < "$dir/$archive.sha256" | grep -Eio '[0-9a-f]{64}' | grep -qix "$actual"; then
  echo "::error::$archive's checksum $actual is not in $archive.sha256:" >&2
  cat "$dir/$archive.sha256" >&2
  exit 1
fi
echo "$archive checksum OK: $actual"
tar -xjf "$dir/$archive" -C "$dir"
php "$dir/nextcloud/occ" maintenance:install --database=sqlite \
  --admin-user=admin --admin-pass="$(openssl rand -hex 16)" --data-dir="$dir/data" > /dev/null

{
  echo "NEXTWIKI_SIGNING_KEY=$dir/nextwiki.key"
  echo "NEXTWIKI_SIGNING_CERT=$dir/nextwiki.crt"
  echo "NEXTCLOUD_OCC=$dir/nextcloud/occ"
} >> "$GITHUB_ENV"
echo "Signing set up with Nextcloud $server."
