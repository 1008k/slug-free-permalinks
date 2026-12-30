# Changelog

## [2.0.3]

- Preserve encoded query arguments when redirecting to canonical URLs.
- Normalize live permalink previews for custom post types and taxonomies.
- Improve documentation and uninstall rewrite handling.

## [2.0.2]

- Restore regular post slug redirects when a matching unattached attachment has its attachment page disabled.

## [2.0.1]

- Restore WordPress standard slug redirects for unresolved regular post slug URLs when using plugin tags.
- Always normalize matched ID routes with outdated secondary identifiers and remove the legacy redirect setting. Leave historical URL redirects to WordPress or dedicated redirect plugins.

## [2.0.0]

Slug-Free Permalinks 2.0 shifts from providing ID-based URLs to extending the native WordPress permalink settings. By using WordPress mechanisms wherever possible and limiting custom routing to what is needed, the new design aims to offer more flexible and extensible URL configuration with safer, more predictable operation.

### Highlights

- Integrate plugin settings into the native WordPress Settings > Permalinks screen.
- Add `%post_type%` and `%custom_field%` to the available tags for regular posts, allowing post type names and existing custom field values in URLs.
- Use `%post_type%` at the start of a structure to avoid adding a literal prefix to other URLs, such as author archives.
- Replace the shared format selector with individual structures using post and term IDs, slugs and existing custom fields. Legacy selections migrate to equivalent individual structures.
- Preview regular post, CPT and taxonomy URLs in real time and edit structures using tag buttons.
- Choose existing custom field names from suggestions and see corresponding tags on fallback identifiers.
- Update compatibility metadata for WordPress 7.2 (tested).
- Combine ID, slug and custom field tags in individual CPT and taxonomy structures.
- Preserve permalink structures and custom field settings for temporarily unavailable content types.

### Breaking changes and upgrade notes

- Remove the separate v1 settings screen. Regular post URL structures are now managed through native WordPress settings.
- If v1 ID-based URLs were enabled for regular posts, the first administrative request after upgrading automatically migrates them to an equivalent custom structure, replacing the existing WordPress permalink structure.
- Depending on the previous structure, URLs that inherit the WordPress permalink prefix, including author archives, custom post types and taxonomies, may change.
- Structures using plugin-specific tags require the plugin. Switch to a structure using only native tags before deactivation and check the impact on existing URLs.
- Limit optional legacy redirects to supported URLs WordPress can resolve and outdated secondary identifiers on matched ID routes; remove alternate slash or hyphen format lookup for unresolved URLs.

Back up your site before upgrading and verify post, term and archive URLs afterward.

## [1.8.0]

- Redirect unresolved URLs in the previous slash or hyphen ID format when legacy redirects are enabled.

## [1.7.0]

- Improve target selection and guidance on the settings screen.
- Refine ID-based URL handling for Polylang language paths.

## [1.6.0]

- Add deactivation guidance and a copyable permalink structure to preserve regular post ID URLs.
- Reduce rewrite checks and permalink processing overhead.

## [1.5.1]

- Update compatibility metadata for WordPress 7.1.
- Improve CI and distribution validation.

## [1.5.0]

- Support ID-based URLs using registered rewrite slugs for post types and taxonomies.
- Reject conflicting rewrite slugs and disable conflicting saved settings.
- Improve rewrite-rule refresh after post type and taxonomy registration and remove stale plugin rules.
- Improve compatibility with language and path-prefixed URLs and existing permalink integrations.

## [1.4.8]

- Prevent unnecessary database writes during settings normalization on public requests.

## [1.4.7]

- Fix canonical ID-based URLs in sitemap and indexing integrations.

## [1.4.6]

- Confirm compatibility with WordPress 7.0.

## [1.4.5]

- Improve internal permalink handling consistency.

## [1.4.4]

- Unify ID-based URL handling with or without Polylang.
- Support language-directory URLs such as `/en/`.

## [1.4.3]

- Preserve Polylang and language-directory permalink prefixes for ID-based URLs.
- Accept prefixed ID routes such as `/en/post/123/` and `/en/category/45/`.

## [1.4.2]

- Add Japanese translation support compatible with Plugin Check.
- Update the distribution package for the latest Plugin Check fixes.

## [1.4.1]

- Remove unnecessary translation loading for Plugin Check compatibility.
- Refine the FAQ and release packaging workflow.

## [1.4.0]

- Rebrand the plugin as Slug-Free Permalinks.
- Add the WordPress.org readme and distribution metadata.
- Add an optional legacy slug redirect setting.

## [1.3.4]

- Add an optional redirect from legacy slug URLs to the current ID-based permalink.

## [1.3.3]

- Add taxonomy support and selectable slash or hyphen formats.
