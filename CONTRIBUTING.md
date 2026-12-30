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
- To update development dependencies without a local Composer installation, manually run **PHP Checks** on a development branch with **Update composer.lock on the selected development branch** enabled. It regenerates and validates the lockfile, then commits only `composer.lock` to that branch if changed. Updates to `main` and tags are excluded. After a lockfile change is committed, the workflow dispatches PHP Checks.
- Check PHP files with `composer check`.
- Apply automatically fixable formatting changes with `composer fix`, then review the diff and run `composer check` again.
- GitHub Actions runs read-only PHP checks for non-draft pull requests that change PHP, Composer, PHPCS configuration, plugin metadata, or the PHP-check workflow. Formatting fixes are manual: select **Apply PHP formatting fixes on the selected development branch** to commit tracked PHP changes and rerun PHP Checks. Manual runs are available on draft branches. Do not combine the formatting and dependency-update options. Jobs with repository write permissions use GitHub-hosted runners.

## GitHub Actions

| Workflow | Trigger | Purpose |
| --- | --- | --- |
| PHP Checks | Non-draft PRs with relevant changes; manual | PHP syntax, Composer validation and coding standards; optional manual formatting or dependency updates |
| WordPress Integration | Manual, PR label `integration-test`, Release | Metadata consistency, release tooling, Plugin Check and real WordPress routing |
| Deploy Test Site | Manual on a trusted branch | Deploy the built plugin to the test site |
| Release | Version tag or manual | Validate, test and publish the distributable |
| Update WordPress.org Listing | Manual on main | Update the published listing without a new plugin version |

## WordPress Integration Tests

Run **WordPress Integration** before merging changes that affect routing, settings, migration or packaging. Select the branch in Actions, or add the `integration-test` label to a PR to test its merge ref once. Remove and re-add the label after further changes to rerun it. Ordinary PR updates do not trigger this workflow.

The workflow checks metadata synchronization before running `node --test tests/scripts/*.test.mjs`, builds the distributable ZIP, runs Plugin Check against the distributable directory, and tests the ZIP in isolated installations of the latest stable WordPress using native PHP 8.3, MySQL 8.4, WP-CLI and Node.js 24. It needs no external test-site credentials.

Keep tests focused on observable plugin behavior and use synthetic fixtures. Use independent WordPress installations for distinct scenarios, and fresh PHP requests after configuration or version changes. Verify HTTP status, redirect destinations and content without automatically following redirects. For migration, install the published v1.8.0 package before replacing it with the ZIP under test. Avoid duplicating WordPress core tests or asserting private implementation details when the behavior can be verified directly.

The automated suite covers settings normalization and validation, native slug redirects and redirect opt-out, v1 slash/hyphen migration, custom-field routes and fallback values, and post/taxonomy ID routes and endpoints. Polylang integration, combined identifiers, duplicate identifiers across objects, encoded slugs and settings-screen interactions are not comprehensively covered; verify affected behavior manually until relevant automated cases exist.

A failed Plugin Check or integration test blocks release publication. Manual deployment and inspection of the settings screen remain useful for changes not covered by the suite.

## Release Workflow

- GitHub is the source of truth for development and review history.
- Decide whether the user-visible change is a patch, minor, or major release and choose a semantic version. Use the planned version with a `-beta` suffix during development; remove the suffix and synchronize metadata before a formal release. The release validator intentionally rejects prerelease versions.
- Add the user-facing change to both `CHANGELOG.md` and `CHANGELOG.en.md`. Keep entries concise; implementation rationale belongs in the Pull Request when it does not affect the long-term product specification.
- Update the `version` field in `plugin-meta.json` and run `node scripts/sync-meta.mjs` to synchronize the plugin header, readmes, and translation metadata.
- Use lists instead of Markdown tables in `readme.txt` because the WordPress.org directory does not reliably display tables. Tables in GitHub READMEs and the official website are unaffected.
- Aim to keep `readme.txt` under 10 KB. Prioritize current features, installation instructions, FAQs and important limitations or migration notices. Normally retain the latest three release sections, but reduce them to two or one if needed to meet the size target. Keep the full history in `CHANGELOG.md` and `CHANGELOG.en.md` and retain the complete-history link.
- Review the changes and the relevant PHP Checks and WordPress Integration results. For changes to the packaging rules, inspect the built distributable. Check affected behavior not covered by CI, including the settings screen and Polylang, before publication.
- Commit and merge the release changes to `main`.
- Push the matching semantic version tag, such as `1.5.1`, to trigger the unified `Release` workflow.
- The `Release` workflow validates release metadata and runs release tooling, Plugin Check and WordPress integration tests before handing the tested ZIP to the separate publishing job. The publishing job validates the version, extracts the tested ZIP, publishes or updates the GitHub Release, and deploys the extracted package to WordPress.org without rebuilding. The tested ZIP is transferred as a workflow artifact with a one-day retention period.
- After the tag push, confirm the `Release` workflow, GitHub Release, and WordPress.org deployment result.
- If a release must be retried for an existing version, run the `Release` workflow manually with that semantic version; the workflow validates the requested version before publishing or deploying.

## Manual test-site deployment

The **Deploy Test Site** workflow manually deploys the selected branch's distributable to the WordPress test site. Merging and releasing do not trigger it. Only deploy trusted branches: the workflow uses test-site SSH credentials and the deployed PHP executes on the test server.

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
