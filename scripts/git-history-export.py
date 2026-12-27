#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Export a vault's git history for `occ nextwiki:import`.

Run it on a machine that has the git repository:

    python3 git-history-export.py /path/to/vault-repo /path/to/export

It writes export/revisions.jsonl (oldest first) and export/blobs/<sha256>.
Only markdown pages are exported. Renames are followed, so every entry
carries the page's current path. Copy the export folder to the server and run

    occ nextwiki:import <wiki-id> /path/to/export
"""

import hashlib
import json
import os
import subprocess
import sys


def git(repo, *args):
    return subprocess.run(["git", "-C", repo, *args], check=True, capture_output=True).stdout


def main():
    if len(sys.argv) != 3:
        print(__doc__)
        return 2
    repo, out = sys.argv[1], sys.argv[2]
    os.makedirs(os.path.join(out, "blobs"), exist_ok=True)

    log = git(repo, "log", "--reverse", "--no-merges", "-M", "--name-status", "-z",
              "--format=%x1e%H%x1f%an%x1f%at%x1f%s").decode("utf-8", "replace")

    identities = {}  # path -> identity id
    next_id = 0
    changes = []  # (identity, path at that time, commit, author, time, subject)
    for record in log.split("\x1e"):
        if not record.strip():
            continue
        header, _, rest = record.partition("\x00")
        header = header.strip("\n")
        commit, author, when, subject = (header.split("\x1f") + ["", "", "", ""])[:4]
        fields = [f for f in rest.strip("\n").split("\x00") if f != ""]
        i = 0
        while i < len(fields):
            status = fields[i].strip()
            if status.startswith("R") or status.startswith("C"):
                old, new = fields[i + 1], fields[i + 2]
                i += 3
                if status.startswith("R") and old in identities:
                    identities[new] = identities.pop(old)
                elif new.lower().endswith(".md"):
                    identities[new] = next_id
                    next_id += 1
                path = new
            else:
                path = fields[i + 1] if i + 1 < len(fields) else ""
                i += 2
                if status.startswith("D"):
                    identities.pop(path, None)
                    continue
                if path not in identities:
                    identities[path] = next_id
                    next_id += 1
            if path.lower().endswith(".md"):
                changes.append((identities[path], path, commit, author, int(when or 0), subject))

    final_path = {ident: path for path, ident in identities.items()}
    head_files = set(git(repo, "ls-files", "-z").decode("utf-8", "replace").split("\x00"))

    written = 0
    with open(os.path.join(out, "revisions.jsonl"), "w", encoding="utf-8") as fh:
        for ident, path, commit, author, when, subject in changes:
            current = final_path.get(ident)
            if current is None or current not in head_files:
                continue
            content = git(repo, "show", f"{commit}:{path}")
            sha = hashlib.sha256(content).hexdigest()
            blob = os.path.join(out, "blobs", sha)
            if not os.path.exists(blob):
                with open(blob, "wb") as b:
                    b.write(content)
            fh.write(json.dumps({"path": current, "blob": sha, "time": when, "author": author,
                                 "commit": commit, "message": subject}, ensure_ascii=False) + "\n")
            written += 1
    print(f"Wrote {written} revisions to {out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
