=== Slug-Free Permalinks - Permalink Settings Extension ===
Contributors: cck23
Tags: permalinks, slugs, custom post types, taxonomy, custom fields
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Extend WordPress permalink settings with IDs, slugs and custom fields for posts, custom post types and taxonomies.

== Description ==

The built-in WordPress settings screen limits custom post types (CPTs) and taxonomies to slugs and do not support custom fields in permalink paths. Slug-Free Permalinks lets you move beyond slug-only URLs—without giving up slugs when you want them—right inside `Settings > Permalinks`. No separate settings page is needed. Free and open source.

**WordPress (standard settings)**

* Regular posts: ID, slug
* Custom post types: slug
* Taxonomies: slug

**With Slug-Free Permalinks**

* Regular posts: ID, slug, custom field
* Custom post types: ID, slug, custom field
* Taxonomies: ID, slug, custom field

Applies to permalink paths, not query-string URLs or custom PHP rewrite rules. Pages are outside the plugin's scope.

Use it to reduce slug management with post IDs, reuse product or legacy CMS migration codes, combine IDs with readable slugs, or keep IDs independent of language-specific slugs. On existing sites, leave the native post structure unchanged and configure only the CPTs or taxonomies you need.

== Features ==

* Native `Settings > Permalinks` integration with live example URLs
* `%post_type%` and `%custom_field%` tags for regular posts
* Individual URL structures for public CPTs and taxonomies with UI support (ID, slug or existing custom field)
* Reads existing field values without creating or editing fields
* No custom database tables or arbitrary 404 slug guessing
* Canonical 301 redirects for matched ID routes with outdated secondary identifiers
* Preserves Polylang language paths for plugin-managed routes

Examples:

* `/%post_type%/%post_id%/` → `/post/123/`
* `/%post_type%/%custom_field%/` → `/product/ABC-123/` (e.g. `_sku` or legacy ID)
* `/%post_type%/%post_id%-%postname%/` → `/books/123-my-book/` (CPT)
* `/%taxonomy%-%term_id%/` → `/category-45/`
* `/%taxonomy%/%term_slug%/` → `/tag/wordpress/`
* `/%post_type%/%post_id%.html` → `/books/123.html` (CPT)

Start regular-post structures with a tag such as `%post_type%` to avoid adding a shared rewrite prefix (`front`) to author archives and other URLs. Individual CPT and taxonomy structures do not set that shared prefix, though they may still conflict with existing routes. In individual structures, separate identifiers with slashes; only ID and slug may share a segment as `ID-slug` or `slug-ID`.

Review inbound links, search traffic and social shares before changing established URLs. See the [README](https://github.com/1008k/slug-free-permalinks) for full tag lists, templates and limitations.

== Custom field identifiers ==

Specify an existing field whose values may be public in URLs. Use a single, unique value per post type or taxonomy: up to 200 ASCII letters, digits, dots, underscores, tildes or hyphens (`.` and `..` are invalid).

Missing, invalid or multiple values use the selected fallback (ID or slug); unsuitable slugs fall back to ID. Ambiguous identifiers may return 404. Previous field values are not tracked.

== Links and known limitations ==

* [Plugin page (English)](https://happas.jp/en/slug-free-permalinks/)
* [Plugin page (Japanese)](https://happas.jp/slug-free-permalinks/)
* [Development repository](https://github.com/1008k/slug-free-permalinks)
* [Support on GitHub Sponsors](https://github.com/sponsors/1008k)

Known limitations:

* Identical registered rewrite slugs across selected post types or taxonomies are rejected on save.
* Only path prefixes exposed by Polylang language home URLs are registered; arbitrary prefixes are not accepted.

== Installation ==

1. Go to `Plugins > Add New`, search for `Slug-Free Permalinks`, then install and activate.
2. Open `Settings > Permalinks` and locate the Slug-Free Permalinks section.
3. For regular posts, set the custom structure (for example `/%post_type%/%post_id%/` or `/%post_type%/%custom_field%/`).
4. Enter structures for any CPTs or taxonomies you want to change and check the live example URL. Leave others blank for default URLs.
5. For `%custom_field%`, pick a suggested field name or enter one manually, choose a fallback.
6. Save changes.

For manual installation, upload the plugin folder to `/wp-content/plugins/` and activate it.

== Frequently Asked Questions ==

= Does this change every post type automatically? =

No. Regular posts follow the native structure; CPTs and taxonomies use only the individual structures you enter.

= Does it redirect every old slug URL? =

No. When regular posts use plugin tags, unresolved single-segment slug URLs under the site or language home are passed to WordPress's standard current-slug (exact match) and old-slug redirect mechanisms, respecting any plugin that disables them. Matched ID routes redirect outdated secondary identifiers on ordinary GET/HEAD requests in the same language path (excluding feeds, pagination and previews). Use a dedicated redirect plugin for other historical URLs.

= Does it support pages? =

No. Pages are intentionally excluded to avoid conflicts with typical page URL structures.

= Does it support taxonomies too? =

Yes. Public taxonomies with UI support can use term IDs, slugs or existing term meta values.

= Can a post type and taxonomy share the same slug? =

No. Selected content types with identical registered rewrite slugs are rejected to keep routes unambiguous.

= Does it work with Polylang or `/en/` language directories? =

Yes. When Polylang exposes `/en/`, the plugin registers `/en/products/123/` and `/en/category/45/` alongside base routes. Domain-based and query-based modes use the URL returned by Polylang without adding extra path prefixes.

= How do I upgrade from v1? =

If v1 managed regular posts, the first admin request after upgrading automatically migrates them to the equivalent `%post_type%` / `%post_id%` custom structure; other sites keep their native structure. CPT and taxonomy selections migrate to individual structures, and rewrite rules refresh on the next request. Back up first and check existing URLs afterward (author archives and other URLs inheriting the prefix may change). The v1 alternate slash/hyphen 404 redirect is removed.

= How can I deactivate without changing regular post URLs? =

`%post_type%` and `%custom_field%` require the plugin. Replace `%post_type%` with `post` or switch to native tags (such as `%post_id%`) before deactivating. A literal prefix may affect other URLs. Check CPT and taxonomy URLs separately.

== Screenshots ==

1. Extended tags and live example URLs in the native WordPress Permalinks screen.
2. Custom field and taxonomy permalink settings.

== Changelog ==

= 2.0.2 =

* Restore regular post slug redirects when a matching unattached attachment has its attachment page disabled

= 2.0.1 =

* Always normalize matched ID routes with outdated secondary identifiers and remove the legacy redirect setting
* Restore WordPress standard slug redirects for unresolved regular post slug URLs when using plugin tags
* Leave historical URL redirects to WordPress or dedicated redirect plugins

= 2.0.0 =

* Redesign as an extension of native WordPress permalink settings integrated into `Settings > Permalinks`
* Add `%post_type%` and `%custom_field%` tags for regular posts (required while active; switch to native tags before deactivation)
* Breaking change: auto-migrate v1 regular post ID settings to an equivalent custom structure; back up and verify URLs afterward
* Replace the shared format selector with individual CPT and taxonomy structures (IDs, slugs, existing custom fields)
* Add live URL previews, tag buttons, field name suggestions, and fallback tags
* Preserve saved settings for temporarily unavailable content types
* Tested with WordPress 7.2
* Remove unresolved alternate slash/hyphen redirects from v1

For the complete release history, see the [English changelog](https://github.com/1008k/slug-free-permalinks/blob/main/CHANGELOG.en.md).
