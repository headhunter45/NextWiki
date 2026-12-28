#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
# SPDX-License-Identifier: AGPL-3.0-or-later
# Builds the app and collects the files for a GitHub release in release/:
#   nextwiki-<version>.tar.gz   the app in a nextwiki/ folder, ready to unpack into
#                               Nextcloud's apps or custom_apps folder
# The version comes from tools/compute-version.sh and is written into the packaged
# appinfo/info.xml, so the app Nextcloud sees always matches the tag.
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

packaged="$(sed -n -E 's/.*<version>([^<]*)<\/version>.*/\1/p' release/nextwiki/appinfo/info.xml | head -n1)"
if [[ "$packaged" != "$version" ]]; then
  echo "build-release: appinfo/info.xml says $packaged, expected $version." >&2
  exit 1
fi

tar -C release -czf "release/nextwiki-$version.tar.gz" --owner=0 --group=0 nextwiki
rm -rf release/nextwiki

echo "Release files for $version:"
ls -1 release
