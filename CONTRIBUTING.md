# Contributing

Follow the [common contribution guidelines](https://github.com/1008k/.github/blob/main/CONTRIBUTING.md). Project-specific instructions take precedence.

Thanks for contributing to Slug-Free Permalinks.

## Repository Layout

- Source files live at the repository root.
- Product behavior and constraints are documented in [docs/project-spec.md](docs/project-spec.md). Keep it focused on the current specification, without a plugin release version; release metadata belongs in `plugin-meta.json` and release history in the changelogs.
- Major design decisions and their rationale are recorded in [docs/project-history.md](docs/project-history.md). Routine changes remain in pull requests and changelogs.
- The distributable plugin is built into `dist/slug-free-permalinks`.
- `dist/` is local build output and is not tracked in Git.
- WordPress.org distribution metadata is maintained in `readme.txt`.

## Local Build

- Keep shared release metadata in `plugin-meta.json`.
- Synchronize metadata into the plugin header, readmes, and translation metadata with `node scripts/sync-meta.mjs`.
- Build the distributable plugin with `node scripts/build-dist.mjs`.
- Build the distributable plugin and versioned ZIP with `node scripts/build-dist.mjs --zip` (requires `zip` on Linux/macOS or the bundled BSD `tar` on Windows).
- Run Plugin Check against `dist/slug-free-permalinks`, not the repository root.

## Supported Environments

- WordPress 6.4+ / PHP 8.2+ support is defined in `plugin-meta.json` and maintained by using only APIs and syntax compatible with those minimum versions. Local QA does not need to pin every older version; verify the actual compatibility of APIs and language features used.
- Older WordPress and PHP versions are outside the support scope. Do not retain or add legacy fallbacks solely for unsupported versions unless a concrete product requirement justifies them.
- `testedUpTo` records the latest WordPress version tested, not a promise that every intermediate version has been tested.
- Keep plugin headers, WordPress.org readme, READMEs, Composer platform/lock metadata, and CI aligned with the metadata source of truth when requirements change.
- Base WordPress support on the current and previous major series, and PHP support on security-supported releases, while considering adoption and maintenance costs. Keep older releases available without promising ongoing maintenance.
- Review obsolete compatibility code when raising minimum requirements; announce the compatibility change in the corresponding release.

## Coding Standards

- Install the development tools with `composer install`.
- To update development dependencies without a local Composer installation, manually run **PHP Checks** on a development branch with **Update composer.lock on the selected development branch** enabled. It regenerates and validates the lockfile, then commits only `composer.lock` to that branch if changed. Updates to `main` and tags are excluded. After a lockfile change is committed, the workflow dispatches PHP Checks and, if the branch changes release inputs, Release Tooling.
- Check PHP files with `composer check`.
- Apply automatically fixable formatting changes with `composer fix`, then review the diff and run `composer check` again.
- GitHub Actions runs PHP checks for non-draft pull requests that change PHP, Composer, PHPCS configuration, plugin metadata, or the PHP-check workflow. If checks fail on a same-repository development branch, the workflow attempts `composer fix` on a GitHub-hosted runner, commits tracked PHP formatting changes without force-pushing, and dispatches PHP Checks for the updated branch, plus Release Tooling when the branch changes its inputs. Fork pull requests remain check-only. Remaining violations require manual correction. Manual runs are available on draft branches; select **Apply PHP formatting fixes on the selected development branch** to request fixes explicitly. Do not combine the formatting and dependency-update options. Jobs with repository write permissions use GitHub-hosted runners.

## Release Tooling Tests

- Run the release tooling tests with `node --test tests/scripts/*.test.mjs`.
- GitHub Actions runs these tests when release metadata, distributable files, Node.js release scripts, their tests, or release workflows change. Draft pull requests are skipped.
- Metadata synchronization is checked before the build test so that the build cannot hide uncommitted metadata drift.

## Studio Smoke Test

- The Studio smoke test builds the shipping artifact, installs it into an isolated Studio site, and checks ID-based links, custom field identifiers and fallbacks, rewrite rules, page precedence, pagination, archive feeds, settings normalization, and one-time v1 migration. It exercises WordPress request parsing but does not replace HTTP-level or Polylang integration testing.
- Create a dedicated Studio site before running it. Studio 1.15 supports PHP 8.2 or newer; the test does not replace verification against the declared PHP minimum.
- Run `powershell -ExecutionPolicy Bypass -File scripts/run-studio-smoke.ps1 -SitePath <Studio site path>`.
- If the WordPress Studio CLI is not the `studio` command on your PATH, also pass `-StudioCommand <path to studio.bat>`.

## WordPress Integration Tests

- Run **WordPress Integration** from GitHub Actions on the desired branch before merging risky changes. It also runs automatically before a release can publish. Alternatively, add the `integration-test` label to a pull request to run it once on the PR merge ref. Remove and re-add the label to run again after changes. Ordinary PR updates do not trigger it.
- The workflow builds the distributable and uses isolated WordPress installations with native PHP 8.3, MySQL and the latest stable WordPress. The existing Studio smoke test is reused through native PHP; HTTP checks assert status codes, redirect destinations and content without following redirects automatically.
- The tests require no external test-site credentials. They use WP-CLI to install WordPress and the shipping ZIP and send HTTP requests to a local PHP server. A failed integration test blocks publication. Verify the first manual run before merging changes to the release workflow.

## Release Workflow

- GitHub is the source of truth for development and review history.
- Decide whether the user-visible change is a patch, minor, or major release and choose a semantic version. Use the planned version with a `-beta` suffix during development; remove the suffix and synchronize metadata before a formal release. The release validator intentionally rejects prerelease versions.
- Add the user-facing change to both `CHANGELOG.md` and `CHANGELOG.en.md`. Keep entries concise; implementation rationale belongs in the Pull Request when it does not affect the long-term product specification.
- Update the `version` field in `plugin-meta.json` and run `node scripts/sync-meta.mjs` to synchronize the plugin header, readmes, and translation metadata.
- Use lists instead of Markdown tables in `readme.txt` because the WordPress.org directory does not reliably display tables. Tables in GitHub READMEs and the official website are unaffected.
- Keep the latest three release sections in `readme.txt`; move older history to `CHANGELOG.md` and `CHANGELOG.en.md` and keep the complete-history link current.
- Run `node scripts/validate-release-metadata.mjs <version>` and `node --test tests/scripts/*.test.mjs`.
- Run `composer check` and rebuild the distributable with `node scripts/build-dist.mjs` when the release changes affect PHP, metadata, or package contents.
- Review `dist/slug-free-permalinks`, run `git diff --check`, and confirm that no unrelated or local-only files are included.
- Commit and merge the release changes to `main`.
- Push the matching semantic version tag, such as `1.5.1`, to trigger the unified `Release` workflow.
- The `Release` workflow requires the WordPress integration tests to pass, validates release metadata, builds the distributable, runs Plugin Check, publishes or updates the GitHub Release, and deploys the same artifact to WordPress.org in that order.
- After the tag push, confirm the `Release` workflow, GitHub Release, and WordPress.org deployment result.
- If a release must be retried for an existing version, run the `Release` workflow manually with that semantic version; the workflow validates the requested version before publishing or deploying.

## Manual test-site deployment

The **Deploy Test Site** workflow manually deploys the selected branch's distributable to the WordPress test site (https://xs956904.xsrv.jp/wp-admin/). Merging and releasing do not trigger it. Only deploy trusted branches: the workflow uses test-site SSH credentials and the deployed PHP executes on the test server.

Configure repository-level settings under **Settings → Secrets and variables → Actions**:

| Setting | Kind | Meaning |
| --- | --- | --- |
| `TEST_SSH_PRIVATE_KEY` | Repository secret | Private key for the SSH public key registered on XServer |
| `TEST_SSH_KNOWN_HOSTS` | Repository secret | Verified SSH host-key entry for the server on port 10022 |
| `TEST_SSH_TARGET` | Repository variable | `user@host:/absolute/path/wp-content/plugins/slug-free-permalinks` |

Enable SSH and register the public key in the XServer panel. Keep the private key only in the GitHub repository secret. Obtain the remote host-key fingerprint through a trusted channel (the server panel or another independently verified connection), then store the corresponding `[hostname]:10022 key-type base64-key` known-hosts line; do not blindly trust an unverified `ssh-keyscan` result. Confirm the absolute deployment path over SSH before running. Put the SSH username, hostname, and destination together in `TEST_SSH_TARGET` (for example, `user@example.com:/home/user/example.com/public_html/wp-content/plugins/slug-free-permalinks`).

To deploy, open **Actions → Deploy Test Site → Run workflow**, choose `main` or a trusted development branch, and run it. Only branches are supported, not tags. The selected commit is built on a GitHub-hosted runner. The workflow builds `dist/slug-free-permalinks` and transfers it using SSH on port 10022 and rsync. It does not alter the database, change plugin activation state, or delete remote files. No version/tag increment is needed.

The plugin header version still comes from `plugin-meta.json`, so multiple test deployments can share the same displayed WordPress version. If the plugin is active, reload WordPress after deployment and check the target pages manually.

## WordPress.org Listing

- Optional WordPress.org assets live in `.wordpress-org/`.
- Common filenames are `icon-128x128.png`, `icon-256x256.png`, `banner-772x250.png`, `banner-1544x500.png`, and `screenshot-1.png`.
- The release workflow syncs `.wordpress-org/` to the WordPress.org `assets/` directory when those files exist.
- To publish listing-only changes without a plugin release, run **Update WordPress.org Listing** manually on `main`. Confirm the readme and assets describe the published version. The workflow checks the local version, plugin header and Stable tag against the public SVN trunk Stable tag and confirms the versioned readme exists. It updates only `readme.txt` in `trunk/` and the stable tag, plus `.wordpress-org/` assets, using the 10up asset update action. Other plugin files are ignored. Assets absent from the repository are deleted from SVN; review asset removals before running. Use **Release** for functional changes.
- Live Preview uses `.wordpress-org/blueprints/blueprint.json`. It installs the published WordPress.org plugin and opens its settings screen in Playground. After syncing, test it from the plugin's WordPress.org Advanced View, then set the preview visibility to `public` only after it works. Do not publish a Live Preview link in the readme or website until the public preview has been verified.

## Notes

- Deployment uses the built artifact in `dist/slug-free-permalinks`, not the repository root.
- If a post type slug and taxonomy slug are identical, their ID-based rewrite rules can conflict.

