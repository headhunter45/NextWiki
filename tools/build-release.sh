#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
# SPDX-License-Identifier: AGPL-3.0-or-later
# Builds the app and collects the files for a GitHub release in release/:
#   nextwiki-<version>.tar.gz   the app in a nextwiki/ folder, ready to unpack into
#                               Nextcloud's apps or custom_apps folder
#   nextwiki-<version>.tar.gz.sig    with signing set up (below): the tarball's signature,
#                               for the Nextcloud app store
# The version comes from tools/compute-version.sh and is written into the packaged
# appinfo/info.xml, so the app Nextcloud sees always matches the tag. The packaged
# CHANGELOG.md is rewritten in the Keep a Changelog form that the app store reads.
#
# Signing is optional. Set all three to sign the app (appinfo/signature.json, checked by
# Nextcloud's integrity check) and the tarball:
#   NEXTWIKI_SIGNING_KEY    path to the app's private key (nextwiki.key)
#   NEXTWIKI_SIGNING_CERT   path to its certificate from Nextcloud (nextwiki.crt)
#   NEXTCLOUD_OCC           path to occ of an installed Nextcloud, used for integrity:sign-app
# Run `npm ci` first.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
version="$(./tools/compute-version.sh)"

npm run build

# What a server needs. Everything else (sources, tests, tooling) stays out.
files=(appinfo lib templates img js css export LICENSE README.md CHANGELOG.md)

rm -rf release
mkdir -p release/nextwiki
for file in "${files[@]}"; do
  if [[ -e "$file" ]]; then
    cp -R "$file" release/nextwiki/
  fi
done
sed -i.bak -E "0,/<version>[^<]*<\/version>/s//<version>$version<\/version>/" release/nextwiki/appinfo/info.xml
rm -f release/nextwiki/appinfo/info.xml.bak

# The app store reads release notes from a "## [<version>]" heading in CHANGELOG.md.
{
  echo "# Changelog"
  echo
  echo "## [$version] - $(date -u +%Y-%m-%d)"
  echo
  if notes="$(./tools/changelog.sh notes 2>/dev/null)"; then
    printf '%s\n' "$notes" | sed -E 's/^(#+) /\1# /'
  else
    echo "Development build."
  fi
} > release/nextwiki/CHANGELOG.md

packaged="$(sed -n -E 's/.*<version>([^<]*)<\/version>.*/\1/p' release/nextwiki/appinfo/info.xml | head -n1)"
if [[ "$packaged" != "$version" ]]; then
  echo "build-release: appinfo/info.xml says $packaged, expected $version." >&2
  exit 1
fi

signing=0
if [[ -n "${NEXTWIKI_SIGNING_KEY:-}" || -n "${NEXTWIKI_SIGNING_CERT:-}" || -n "${NEXTCLOUD_OCC:-}" ]]; then
  for var in NEXTWIKI_SIGNING_KEY NEXTWIKI_SIGNING_CERT NEXTCLOUD_OCC; do
    if [[ ! -f "${!var:-}" ]]; then
      echo "build-release: signing needs $var to name an existing file." >&2
      exit 1
    fi
  done
  signing=1
  php "$NEXTCLOUD_OCC" integrity:sign-app \
    --privateKey="$NEXTWIKI_SIGNING_KEY" \
    --certificate="$NEXTWIKI_SIGNING_CERT" \
    --path="$PWD/release/nextwiki"
fi

tar -C release -czf "release/nextwiki-$version.tar.gz" --owner=0 --group=0 nextwiki
rm -rf release/nextwiki

if [[ "$signing" == 1 ]]; then
  openssl dgst -sha512 -sign "$NEXTWIKI_SIGNING_KEY" "release/nextwiki-$version.tar.gz" \
    | openssl base64 -A > "release/nextwiki-$version.tar.gz.sig"
fi

echo "Release files for $version:"
ls -1 release
