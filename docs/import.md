# Moving an existing vault into NextWiki

1. Create the wiki folder in your Nextcloud files or in a Team folder, and share it read-write with editors and read-only with readers.
2. Copy the vault's files into it with the desktop client, leaving out `.git`.
3. Open NextWiki and register the folder as a wiki. Every page is indexed and gets a first revision.
4. Optional: bring the git history. On the machine with the repository, run

   ```sh
   python3 scripts/git-history-export.py /path/to/vault-repo /tmp/vault-history
   ```

   copy `/tmp/vault-history` to the server, and run

   ```sh
   occ nextwiki:import <wiki-id> /path/to/vault-history
   ```

   Older revisions appear in each page's history with their commit message and author.
5. Optional: publish every page as a starting point, so readers see the whole wiki at once:

   ```sh
   occ nextwiki:import <wiki-id> --publish-baseline=<your-user-id>
   ```

6. Point Obsidian on each workstation at the desktop client's copy of the folder, then stop syncing the old folder.
