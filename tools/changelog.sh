#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
# SPDX-License-Identifier: AGPL-3.0-or-later
# Helpers for CHANGELOG.md, the source of truth for release notes.
#
# CHANGELOG.md starts with a first-level header naming the release it describes:
#   # Changelog for 1.2.3
# followed by Markdown release notes. HTML comments are ignored.
#
# Usage:
#   tools/changelog.sh get-version         print the version named in the header
#   tools/changelog.sh notes               print the release notes (no header);
#                                          fails if there are none
#   tools/changelog.sh reset [--force] [version]
#                                          start the next version: empty the notes and
#                                          set the version in the header, package.json,
#                                          package-lock.json and appinfo/info.xml. The version
#                                          defaults to the latest release + 0.0.1.
#                                          Refuses if the current notes have not been
#                                          released (no <version> tag), unless --force.
# CHANGELOG_FILE overrides the file (default: <project root>/CHANGELOG.md).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
CHANGELOG_FILE="${CHANGELOG_FILE:-$PROJECT_ROOT/CHANGELOG.md}"

die() { echo "changelog: $*" >&2; exit 1; }
[[ -f "$CHANGELOG_FILE" ]] || die "$CHANGELOG_FILE does not exist. Create it with a '# Changelog for <version>' header."

# Prints the first first-level header line, if any.
header_line() { awk '/^# / { print; exit }' "$CHANGELOG_FILE"; }

get_version() {
  local header version
  header="$(header_line)"
  [[ -n "$header" ]] || die "$CHANGELOG_FILE has no first-level header ('# Changelog for <version>')."
  version="$(printf '%s\n' "$header" | sed -n -E 's/^# +[Cc]hangelog for +v?([^ ]+) *$/\1/p')"
  [[ -n "$version" ]] || die "header '$header' does not look like '# Changelog for <version>'."
  printf '%s\n' "$version"
}

notes() {
  local out
  out="$(awk '
    function flush_blank() { for (; pending > 0; pending--) print "" }
    BEGIN { seen_header = 0; incomment = 0; started = 0; pending = 0 }
    !seen_header { if ($0 ~ /^# /) seen_header = 1; next }
    {
      line = $0; text = ""
      while (length(line) > 0) {
        if (incomment) {
          i = index(line, "-->")
          if (i == 0) line = ""; else { line = substr(line, i + 3); incomment = 0 }
        } else {
          i = index(line, "<!--")
          if (i == 0) { text = text line; line = "" }
          else { text = text substr(line, 1, i - 1); line = substr(line, i + 4); incomment = 1 }
        }
      }
      if (text ~ /^[ \t\r]*$/) {
        if ($0 ~ /^[ \t\r]*$/ && started) pending++     # genuine blank line
        next                                            # comment-only line: drop
      }
      if (started) flush_blank()
      pending = 0; started = 1
      print text
    }' "$CHANGELOG_FILE")"
  [[ -n "$out" ]] || die "$CHANGELOG_FILE has no release notes under its header. Describe what changed in this release (HTML comments do not count)."
  printf '%s\n' "$out"
}

# Greatest <major>.<minor>.<patch> release tag reachable from HEAD (older tags have a "v").
latest_release() {
  git -C "$PROJECT_ROOT" tag --merged HEAD | sed -n -E 's/^v?([0-9]+\.[0-9]+\.[0-9]+)$/\1/p' \
    | sort -t. -k1,1n -k2,2n -k3,3n | tail -n1
}

set_json_version() {
  node -e '
    const fs = require("node:fs");
    const [file, version] = process.argv.slice(1);
    const text = fs.readFileSync(file, "utf8");
    const next = text.replace(/^(\s*"version":\s*)"[^"]*"/m, (_, key) => `${key}"${version}"`);
    if (JSON.parse(next).version !== version) throw new Error(`no version field in ${file}`);
    fs.writeFileSync(file, next);
  ' "$1" "$2"
}


# package-lock.json repeats the version under packages[""].
set_lock_version() {
  node -e '
    const fs = require("node:fs");
    const [file, version] = process.argv.slice(1);
    const text = fs.readFileSync(file, "utf8");
    const lock = JSON.parse(text);
    lock.version = version;
    if (lock.packages && lock.packages[""]) lock.packages[""].version = version;
    const indent = /^\{\n([ \t]+)/.exec(text)?.[1] ?? "\t";
    fs.writeFileSync(file, JSON.stringify(lock, null, indent) + "\n");
  ' "$1" "$2"
}

set_info_xml_version() {
  local file="$1" version="$2"
  grep -q '<version>[^<]*</version>' "$file" || die "no <version> in $file"
  sed -i.bak -E "0,/<version>[^<]*<\/version>/s//<version>$version<\/version>/" "$file"
  rm -f "$file.bak"
}

reset() {
  local force=0 version="" current latest file
  for arg in "$@"; do
    case "$arg" in
      --force) force=1 ;;
      -*) die "unknown option '$arg'" ;;
      *) version="$arg" ;;
    esac
  done

  current="$(get_version)"
  if [[ "$force" != 1 ]] \
    && ! git -C "$PROJECT_ROOT" rev-parse -q --verify "refs/tags/$current" >/dev/null \
    && ! git -C "$PROJECT_ROOT" rev-parse -q --verify "refs/tags/v$current" >/dev/null; then
    die "$current has not been tagged, so resetting would discard unreleased notes. Use --force if that is what you want."
  fi

  if [[ -z "$version" ]]; then
    latest="$(latest_release)"
    [[ -n "$latest" ]] || die "there is no release tag to count from. Pass the next version."
    version="${latest%.*}.$((${latest##*.} + 1))"
  fi
  version="${version#v}"
  [[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "'$version' is not a version like 1.2.3."

  set_json_version "$PROJECT_ROOT/package.json" "$version"
  set_lock_version "$PROJECT_ROOT/package-lock.json" "$version"
  set_info_xml_version "$PROJECT_ROOT/appinfo/info.xml" "$version"
  cat > "$CHANGELOG_FILE" <<EOF
# Changelog for $version

<!--
  Release notes for the next release. Write Markdown below this comment.
  Everything under the header (HTML comments excluded) becomes the GitHub release
  notes; the release version itself comes from the tag. See AGENTS.md.
-->
EOF

  echo "Started $version. Commit the changes, then tag that commit $version-dev."
}

case "${1:-}" in
  get-version) get_version ;;
  notes) notes ;;
  reset) shift; reset "$@" ;;
  -h|--help|"") sed -n '4,21p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; [[ -n "${1:-}" ]] ;;
  *) die "unknown command '$1' (try --help)" ;;
esac
