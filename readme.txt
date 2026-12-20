=== Slug-Free Permalinks - Permalink Settings Extension ===
Contributors: cck23
Tags: permalinks, slugs, custom post types, taxonomy, custom fields
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.0.2-beta.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Extend WordPress permalink settings with IDs, slugs and custom fields for posts, custom post types and taxonomies.

== Description ==

Slug-Free Permalinks extends the native WordPress permalink settings. Choose supported IDs, slugs and existing custom field values to design URLs for regular posts, custom post types and taxonomies, all from Settings > Permalinks. No separate settings page is needed. Free and open source.

**WordPress (standard settings)**

* Regular posts: ID, slug
* Custom post types: slug
* Taxonomies: slug

**With Slug-Free Permalinks**

* Regular posts: ID, slug, custom field
* Custom post types: ID, slug, custom field
* Taxonomies: ID, slug, custom field

This comparison covers permalink paths, not query-string URLs or custom PHP rewrite rules. Pages are outside the plugin's scope.

Configure regular posts with the standard WordPress custom structure. Set individual structures for custom post types and taxonomies, or leave them on their default URLs. Reduce editorial slug management, reuse product codes, or combine IDs with readable slugs.

== Features ==

* Native Settings > Permalinks integration
* Live example URLs for regular posts, custom post types and taxonomies
* Post type and custom field tags `%post_type%` and `%custom_field%` for regular posts
* Individual structures combining IDs, slugs and existing custom fields for public custom post types and taxonomies with UI support
* Reuse existing custom field values without creating or editing fields
* No custom database tables or arbitrary 404 slug guessing
* Canonical redirects for matched ID routes with outdated secondary identifiers
* Language paths exposed by Polylang for plugin-managed routes

Use `%post_type%` or `%taxonomy%` to incorporate the content type into the URL structure independently of that identifier.

Examples:

* `/%post_type%/%post_id%/` → `/post/123/`
* `/%post_type%/%custom_field%/` → `/post/ABC-123/` or `/product/ABC-123/` (for example, a product field `_sku`)
* `/%post_type%/%post_id%-%postname%/` → `/books/123-my-book/` (custom post type)
* `/%taxonomy%-%term_id%/` → `/category-45/`
* `/%taxonomy%/%term_slug%/` → `/tag/wordpress/`
* `/%post_type%/%post_id%.html` → `/books/123.html` (custom post type)

Prefer a tag such as `%post_type%` at the start of the native regular-post structure. A literal prefix before the first tag can also change author archives and other WordPress URLs that inherit the shared rewrite prefix. Individual custom post type and taxonomy structures do not set this shared prefix, but can still conflict with existing routes.

Separate identifiers with slashes in individual CPT and taxonomy structures. Only ID and slug may share a segment, in either order, separated by a hyphen.

See the [README](https://github.com/1008k/slug-free-permalinks) for available tags, structure templates and limitations.

== Custom field identifiers ==

Enter the name of an existing field whose value may be public in URLs. The plugin reads the value without editing it. Use unique single values within a post type or taxonomy: up to 200 ASCII letters, digits, dots, underscores, tildes and hyphens. A single dot and two dots are invalid.

Missing, invalid or multiple values use the selected fallback (ID or slug); an unsuitable slug falls back to ID. Ambiguous identifiers may return 404. Previous field values are not tracked.

== A focused, predictable change ==

Matched ID routes with outdated secondary identifiers redirect to their canonical permalinks.

On an existing site, leave the native post structure unchanged and configure only the custom post types or taxonomies you need.

If your site already has many established slug-based URLs, review existing inbound links, search traffic, social shares, and editorial workflow assumptions before enabling it.

* [Plugin page (English)](https://happas.jp/en/slug-free-permalinks/)
* [Plugin page (Japanese)](https://happas.jp/slug-free-permalinks/)
* [Development repository](https://github.com/1008k/slug-free-permalinks)

If you find it useful, you can [support the project on GitHub Sponsors](https://github.com/sponsors/1008k).

Known limitations:

* The settings screen rejects selected post types or taxonomies with identical registered rewrite slugs.
* Only path prefixes exposed by Polylang language home URLs are registered as prefixed ID routes; arbitrary prefixes are not accepted.

== Installation ==

1. In the WordPress admin screen, go to `Plugins > Add New`.
2. Search for `Slug-Free Permalinks`.
3. Click `Install Now`, then activate the plugin.
4. Go to `Settings > Permalinks` and find the Slug-Free Permalinks section.
5. Configure regular posts with the standard custom structure, for example `/%post_type%/%post_id%/` or `/%post_type%/%custom_field%/`.
6. For custom fields, choose a suggested field name or enter it manually, then select a fallback.
7. Enter an individual structure for each custom post type or taxonomy and check the live example URL. Leave the others blank to use their default URLs.
8. Save changes.

If you prefer manual installation, upload the plugin folder to `/wp-content/plugins/` and activate it from the `Plugins` screen.

== Frequently Asked Questions ==

= Does this change every post type automatically? =

No. Regular posts follow the native structure, and custom post types and taxonomies use their individual structures.

= Does it redirect every old slug URL? =

No. For regular posts using the plugin's custom permalink tags, unresolved single-segment slug URLs directly under the site or current language home are passed to WordPress's standard current-slug and old-slug redirect mechanisms. Current slugs must match exactly. If another plugin disables WordPress's standard slug guessing or redirects, that restriction is respected. Matched ID routes may redirect outdated secondary identifiers on ordinary GET or HEAD requests in the same language path, excluding feeds, pagination and previews. The plugin does not infer or manage previous permalink structures or identifier histories. Use a dedicated redirect plugin for old URLs that WordPress cannot redirect.

= Does it support pages? =

No. Pages are intentionally excluded to avoid conflicts with typical WordPress page permalink structures.

= Does it support taxonomies too? =

Yes. Public taxonomies with UI support can use term IDs, slugs or existing term meta values in their individual structures.

= Can a post type and taxonomy share the same slug? =

The settings screen rejects selected post types or taxonomies with identical registered rewrite slugs, keeping the ID-based routes unambiguous.

= Does it work with Polylang or language-directory URLs such as `/en/`? =

Plugin-managed routes use the language home URL returned by Polylang instead of accepting arbitrary path prefixes.

For example, when Polylang exposes `/en/` as a language path, the plugin registers `/en/products/123/` and `/en/category/45/` alongside the base routes. Domain-based or query-based language modes continue to use the URL returned by Polylang without inventing an extra path prefix.

= How do I upgrade from v1? =

If v1 managed regular post URLs, the first administrative request after upgrading automatically sets the equivalent structure using `%post_type%` and `%post_id%`, and removes the legacy post route. Sites without v1 regular post routing keep their native structure. Existing custom post type and taxonomy selections migrate to equivalent individual structures. The next request refreshes rewrite rules after native structure migration. Back up before upgrading and check existing URLs afterward: WordPress may change author archives and other URLs that inherit the permalink prefix. The v1 redirect for unresolved alternate slash or hyphen formats is no longer available.

= How can I deactivate the plugin without changing regular post URLs? =

Regular posts using only native tags such as `%post_id%` do not need the plugin. Both `%post_type%` and `%custom_field%` require the plugin. Replace `%post_type%` with `post` or choose a native structure before deactivation. A literal prefix may affect other URLs. Check custom post type and taxonomy URLs separately.

== Screenshots ==

1. Extended tags and live example URLs in the native WordPress Permalinks screen.
2. Custom field and taxonomy permalink settings.

== Changelog ==

= 2.0.2-beta.2 =

* Restore regular post slug redirects when a matching unattached attachment has its attachment page disabled

= 2.0.1 =

* Always normalize matched ID routes with outdated secondary identifiers and remove the legacy redirect setting
* Restore WordPress standard slug redirects for unresolved regular post slug URLs when using plugin tags
* Leave historical URL redirects to WordPress or dedicated redirect plugins

= 2.0.0 =

* Redesign Slug-Free Permalinks as an extension of native WordPress permalink settings, aiming for greater flexibility and more predictable operation
* Integrate settings into Settings > Permalinks and add the %post_type% and %custom_field% tags for regular posts
* Breaking change: automatically migrate v1 regular post ID settings to an equivalent WordPress custom structure, replacing the previous native structure
* Back up before upgrading and verify post, term and archive URLs afterward; URLs that inherit the WordPress permalink prefix may change
* Plugin-specific tags require the plugin; switch to native tags before deactivation
* Replace the shared format selector with individual structures for custom post types and taxonomies, including post and term IDs, slugs and existing custom fields
* Preview regular post, CPT and taxonomy URLs in real time and edit structures using tag buttons
* Choose existing custom field names from suggestions and see corresponding tags on fallback identifiers
* Preserve saved structures and custom field settings when a content type is temporarily unavailable
* Tested with WordPress 7.2
* Limit optional legacy redirects to supported URLs WordPress can resolve and outdated secondary identifiers on matched ID routes; remove alternate slash or hyphen format lookup for unresolved URLs

For the complete release history, see the [English changelog](https://github.com/1008k/slug-free-permalinks/blob/main/CHANGELOG.en.md).
