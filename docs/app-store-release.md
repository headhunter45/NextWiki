<!--
  - SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Releasing NextWiki on the Nextcloud app store

This covers getting NextWiki into the [Nextcloud app store](https://apps.nextcloud.com) and
publishing each release there. The GitHub side of a release (tags, changelog, the Release
workflow) is in [AGENTS.md](../AGENTS.md#releasing).

The only step that waits on someone else is the certificate review, so start there.

## What the store checks

- **Archive:** a `.tar.gz` under 20 MB with a single top folder named `nextwiki`, the app id.
  It may not contain `.git`. [tools/build-release.sh](../tools/build-release.sh) builds exactly
  this and leaves out sources, tests and tooling.
- **info.xml:** validated against Nextcloud's
  [app-info.xsd](https://github.com/nextcloud/server/blob/master/resources/app-info.xsd), in that
  file's element order. The version must be semver, and `max-version` may be at most the latest
  Nextcloud release plus one.
- **CHANGELOG.md:** the store shows the notes under a `## [<version>]` heading. The release build
  rewrites the packaged changelog with that heading, so the repository's own format can stay as
  it is.
- **Signature:** every release carries a SHA-512 signature of the archive made with the app's
  private key. The store checks it against the certificate that Nextcloud signed for the app.

## The rules that matter for NextWiki

From the [store rules](https://docs.nextcloud.com/server/stable/developer_manual/app_publishing_maintenance/publishing.html):

- **Licence:** AGPL-3.0-or-later or compatible. NextWiki is AGPL.
- **Name:** may not contain "Nextcloud". "NextWiki" is fine.
- **Public API only:** NextWiki uses `OCP` only. CI checks this with Psalm against Nextcloud 32
  to 35.
- **Clean up on uninstall:** not done yet. NextWiki leaves its tables, app data, page history and
  installed plugins behind. It needs an uninstall repair step, and a decision on whether
  uninstalling should delete page history. This should be settled before the first store release.
- **Say what it does, including what updates add:** the info.xml description and the changelog
  cover this.
- **Contact:** the bug tracker link in info.xml.

## One-time setup

Do these steps on your own computer. The private key stays there and in the GitHub secret, and
never goes into the repository.

1. **Make an app store account** at <https://apps.nextcloud.com> and verify its email address.
   The certificate request is filed under that address.

2. **Create the key and a certificate request.** The common name must be the app id:

   ```bash
   mkdir -p ~/.nextcloud/certificates && cd ~/.nextcloud/certificates
   openssl req -nodes -newkey rsa:4096 -keyout nextwiki.key -out nextwiki.csr -subj "/CN=nextwiki"
   chmod 600 nextwiki.key
   ```

   Keep a backup of `nextwiki.key` somewhere safe. If it's lost, a new certificate has to be
   requested.

3. **Request the certificate.** Either submit `nextwiki.csr` at
   <https://apps.nextcloud.com/developer/apps/submit>, which opens the pull request for you, or
   open a pull request yourself that adds it as `nextwiki/nextwiki.csr` to
   <https://github.com/nextcloud/app-certificate-requests>. A Nextcloud admin reviews it, usually
   within days.

4. **Save the certificate.** When the request is merged, the signed certificate appears as
   `nextwiki/nextwiki.crt` in that repository. Save it as
   `~/.nextcloud/certificates/nextwiki.crt`, without extra blank lines.

5. **Register the app** at <https://apps.nextcloud.com/developer/apps/new>. Paste the contents of
   `nextwiki.crt` and this signature of the app id:

   ```bash
   echo -n "nextwiki" | openssl dgst -sha512 -sign ~/.nextcloud/certificates/nextwiki.key | openssl base64
   ```

6. **Create an API token** in your app store account settings.

7. **Add three secrets** to the GitHub repository, under Settings > Secrets and variables >
   Actions:

   | Secret | Value |
   | :--- | :--- |
   | `APP_PRIVATE_KEY` | The whole of `nextwiki.key` |
   | `APP_PUBLIC_CRT` | The whole of `nextwiki.crt` |
   | `APPSTORE_TOKEN` | The API token |

8. **Add a screenshot.** The store shows screenshots from `<screenshot>` elements in info.xml,
   placed after `<repository>`. Each is an HTTPS link to an image, such as a file in `img/`
   linked through `raw.githubusercontent.com`. This is optional but makes the listing far more
   useful.

## Publishing a release

With the secrets in place, a release reaches the store as part of the normal release steps in
[AGENTS.md](../AGENTS.md#releasing):

1. Tag the release on `develop` and push the tag. CI builds the app, signs it and drafts the
   GitHub release with `nextwiki-<version>.tar.gz` and `nextwiki-<version>.tar.gz.sig`.
2. Run the **Release** workflow with the tag. It rebuilds and signs the app, publishes the GitHub
   release, and then sends the tarball's download link and signature to the store. A tag with a
   suffix, such as `v0.2.0-rc1`, goes in as a nightly.
3. Check the listing at <https://apps.nextcloud.com/apps/nextwiki>.

How signing works: [.github/scripts/setup-signing.sh](../.github/scripts/setup-signing.sh) writes
the key and certificate to temporary files and installs a throwaway Nextcloud. Then
[tools/build-release.sh](../tools/build-release.sh) runs `occ integrity:sign-app`, which adds
`appinfo/signature.json` for Nextcloud's integrity check, and signs the tarball with `openssl`.
The `Signing check` job in CI does the same with a throwaway key on every pull request, so a
broken signing step shows up before a release depends on it.

### By hand

If the workflow can't reach the store, publish from your own computer:

```bash
openssl dgst -sha512 -sign ~/.nextcloud/certificates/nextwiki.key nextwiki-<version>.tar.gz | openssl base64 -A
```

Then give <https://apps.nextcloud.com/developer/apps/releases/new> the tarball's GitHub download
link and that signature. Use the tarball from the GitHub release, since the signature only
matches those exact bytes.

## If something goes wrong

- **"The signature could not be validated":** the tarball was rebuilt after it was signed, or the
  key and certificate don't belong together. Publish the tarball and `.sig` from the same build.
- **"The app is not registered yet":** finish step 5 first.
- **info.xml errors:** run
  `xmllint --noout --schema app-info.xsd appinfo/info.xml` with the xsd from the Nextcloud server
  repository, and check the element order.
- **A lost or leaked key:** ask for the certificate to be revoked in
  `nextcloud/app-certificate-requests`, then start again at step 2.
