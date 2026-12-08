# Slug-Free Permalinks

Japanese: [README-ja.md](README-ja.md)

Plugin page: [English](https://happas.jp/en/slug-free-permalinks/) | [Japanese](https://happas.jp/slug-free-permalinks/)

WordPress.org: [Plugin directory](https://wordpress.org/plugins/slug-free-permalinks/)

Changelog: [English](CHANGELOG.en.md) | [Japanese](CHANGELOG.md)

Slug-Free Permalinks extends WordPress permalink settings with ID-based URLs and URLs based on existing custom fields, so you can manage URLs independently of editorial slugs.

## Why This Plugin Exists

WordPress slugs are useful, but in day-to-day operation they can become unnecessary overhead.

This plugin is aimed at sites where:

- editors do not want to think about slugs every time they publish posts or add categories and tags
- multibyte characters can make URLs long and hard to read when they are encoded
- changing a title later should not leave the URL and the content title out of sync

Use IDs or existing identifiers such as product codes and migration IDs to keep URL management separate from titles and language-specific slugs.

It is a better fit for new sites, structured-content setups, or projects that are still deciding their permalink policy.

If a site already has a large volume of published content and established slug-based URLs, review the migration impact carefully before enabling it. Existing inbound links, search traffic, social shares, and editorial workflow assumptions may all be affected.

## Features

- Configure everything in the native WordPress `Settings > Permalinks` screen
- Select `%post_type%` or `%custom_field%` from the native available tags to use a post type name or custom field in regular post URLs
- Set an individual URL structure for each supported public custom post type or taxonomy using IDs, slugs or existing custom fields
- Optionally redirect supported legacy URLs
- Preserve language paths exposed by Polylang for plugin-managed routes

## Getting started

1. Install and activate Slug-Free Permalinks from `Plugins > Add New`.
2. Open `Settings > Permalinks`.
3. For regular posts, use the standard custom structure, such as `/%post_type%/%post_id%/` for IDs or `/%post_type%/%custom_field%/` for custom field values.
4. Enter a structure for each custom post type or taxonomy you want to change and check the live example URL. Leave the others blank to keep their default URLs.
5. If a structure uses `%custom_field%`, enter the existing field name and select a fallback (ID or slug, labeled with its corresponding tag). Save changes.

For manual installation, upload the `slug-free-permalinks` folder to `/wp-content/plugins/` and activate it.

### Available tags

Regular posts support the native WordPress tags plus `%post_type%` and `%custom_field%`. The following tags are available in the individual structure fields.

| Tag | Custom post types | Taxonomies | Value |
| --- | --- | --- | --- |
| `%post_type%` | Yes | — | Post type rewrite slug |
| `%taxonomy%` | — | Yes | Taxonomy rewrite slug |
| `%post_id%` | Yes | — | Post ID |
| `%postname%` | Yes | — | Stored post slug |
| `%term_id%` | — | Yes | Term ID |
| `%term_slug%` | — | Yes | Stored term slug |
| `%custom_field%` | Yes | Yes | Existing post or term meta value |

The base tags use the registered rewrite slug, or the registered name if no slug is specified. For categories and tags, they respect the native category and tag base settings.

### Avoid unintended changes to other URLs

In the native regular-post permalink structure, prefer starting with a tag, such as `%post_type%`. A literal prefix before the first tag becomes WordPress's shared rewrite prefix (`front`). For example, `/catalog/%post_id%.html` can change author archive URLs from `/author/admin/` to `/catalog/author/admin/`, as well as custom post type and taxonomy URLs that inherit the prefix (`with_front`). Use `/%post_type%/%post_id%.html` to avoid introducing that shared prefix; regular posts expand `%post_type%` to `post`.

Literal prefixes in the plugin's individual CPT and taxonomy structures do not set WordPress's shared rewrite prefix, but may still collide with existing routes. These prefixes are allowed, not required. Check existing URLs when changing a previously established native structure, including when removing a literal prefix.

### Structure templates

| Use case | Structure | Example URL |
| --- | --- | --- |
| Regular post ID | `/%post_type%/%post_id%/` | `/post/123/` |
| Book ID | `/%post_type%/%post_id%/` | `/books/123/` |
| Product code (field `_sku`) | `/%post_type%/%custom_field%/` | `/product/ABC-123/` |
| Custom extension (CPT) | `/%post_type%/%post_id%.html` | `/books/123.html` |
| Custom post slug | `/%post_type%/%postname%/` | `/books/my-book/` |
| Category ID | `/%taxonomy%-%term_id%/` | `/category-45/` |
| Tag slug | `/%taxonomy%/%term_slug%/` | `/tag/wordpress/` |
| Term code | `/%taxonomy%/%custom_field%/` | `/product-category/SHIRTS/` |

For custom post types and taxonomies, start with `/`, include a fixed URL namespace and exactly one identifier tag. The live examples use illustrative values rather than actual content and do not validate the structure. The examples assume matching native trailing-slash settings; the final slash follows WordPress, not the individual input. Slug tags use the leaf slug, not its parent path. Ambiguous slugs may return 404. Test existing pages and archives for collisions before using a custom namespace.

### Custom field identifiers

Use a field whose values may be public in URLs. The plugin reads existing values; it does not create or edit custom fields.

Use a single, unique value per post or term within its post type or taxonomy, up to 200 ASCII characters using letters, digits, dots, underscores, tildes or hyphens. A lone dot or two dots are invalid. Missing, invalid or multiple values use the selected fallback; an unsuitable slug falls back to the object ID. Ambiguous identifiers may return 404. Changing a field value can change its URL; previous values are not tracked.

### Upgrading from v1

If v1 managed regular post URLs, the first administrative request after upgrading automatically sets the equivalent structure using `%post_type%` and `%post_id%`, and removes the legacy post route. Back up the site before upgrading: WordPress may change author archives and other URLs that inherit the permalink prefix. Check existing URLs after upgrading. Sites without v1 regular post routing keep their native structure. Existing custom post type and taxonomy selections are migrated to equivalent individual structures with literal URL bases. The v1 redirect for unresolved alternate slash or hyphen formats is no longer available.

## FAQ

**Does the plugin work with pages?**

No. Pages are intentionally excluded to avoid conflicts with common WordPress page structures and existing permalink configurations.

The plugin focuses on regular posts, custom post types, and taxonomies.

---

**Does it redirect every old slug URL?**

No. Slug-Free Permalinks intentionally avoids aggressive 404-based slug guessing.

Redirects use content WordPress can already resolve. Unrelated 404 URLs are not searched. Previous custom field values are not tracked.

---

**Why doesn't the plugin attempt slug lookups on every 404?**

Performing slug lookups for every 404 request can introduce unnecessary database queries, especially on large sites or when bots crawl invalid URLs.

Slug-Free Permalinks prioritizes performance and reliability over aggressive URL guessing.

---

**Can a post type and taxonomy share the same slug?**

The settings screen rejects a selection where a post type and taxonomy share the same registered rewrite slug. Using distinct slugs keeps the ID-based routes unambiguous.

---

**Does it work with Polylang or language-directory URLs such as `/en/`?**

Plugin-managed routes use the language home URL returned by Polylang instead of accepting arbitrary path prefixes.

For example, when Polylang exposes `/en/` as a language path, Slug-Free Permalinks registers `/en/products/123/` and `/en/category/45/` alongside the base routes. Domain-based or query-based language modes continue to use the URL returned by Polylang without inventing an extra path prefix.

**How can I deactivate the plugin without changing regular post URLs?**

Regular posts using only standard WordPress tags, such as `%post_id%`, do not require this plugin. Both `%post_type%` and `%custom_field%` require the plugin. Replace `%post_type%` with `post` or choose a native structure before deactivation. A literal prefix may affect other URLs. Custom field values cannot generally be preserved using native tags alone. Check custom post type and taxonomy URLs separately.

## Requirements

- WordPress 6.4 or later
- Tested through WordPress 7.1
- PHP 8.2 or later

These are the supported minimum versions. Older WordPress and PHP releases are outside the support scope.

## Notes

- The settings screen rejects selected post types or taxonomies with identical registered rewrite slugs.
- For overlapping CPT archive feed routes, reserved feed identifiers fall back to the configured alternative.
- Only path prefixes exposed by Polylang language home URLs are registered as prefixed ID routes; arbitrary prefixes are not accepted.
- Contributor and release workflow notes are documented in [CONTRIBUTING.md](CONTRIBUTING.md).

## Support

Slug-Free Permalinks is completely free to use. If you find it useful, you're welcome to support the project on GitHub Sponsors.

[Support the project on GitHub Sponsors](https://github.com/sponsors/1008k)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
