# Slug-Free Permalinks

![Slug-Free Permalinks](brand/eyecatch.webp)

Japanese: [README-ja.md](README-ja.md)

Plugin page: [English](https://happas.jp/en/slug-free-permalinks/) | [Japanese](https://happas.jp/slug-free-permalinks/)

WordPress.org: [Plugin directory](https://wordpress.org/plugins/slug-free-permalinks/)

Changelog: [English](CHANGELOG.en.md) | [Japanese](CHANGELOG.md)

**More flexibility for WordPress permalinks.**

The built-in WordPress settings screen limits custom post types (CPTs) and taxonomies to slugs and do not allow custom field values in permalink paths. Slug-Free Permalinks lets you move beyond slug-only URLs—without giving up slugs when you want them—by choosing supported IDs, slugs and existing custom field values right from the familiar `Settings > Permalinks` screen. No separate settings page is needed. Free and open source.

## Permalink identifiers at a glance

**WordPress (standard settings)**

| Content type | ID | Slug | Custom field |
| --- | :---: | :---: | :---: |
| Regular posts | ✓ | ✓ | — |
| Custom post types | — | ✓ | — |
| Taxonomies | — | ✓ | — |

**With Slug-Free Permalinks**

| Content type | ID | Slug | Custom field |
| --- | :---: | :---: | :---: |
| Regular posts | ✓ | ✓ | ✓ |
| Custom post types | ✓ | ✓ | ✓ |
| Taxonomies | ✓ | ✓ | ✓ |

You can also use `%post_type%` and `%taxonomy%` to incorporate the post type or taxonomy into the URL structure, independently of the identifier you choose.

The comparison covers identifiers in human-readable permalink paths using the standard configuration, not query-string URLs or custom PHP rewrite rules. Pages are outside the plugin's scope.

## Features

- Configure everything in the native WordPress `Settings > Permalinks` screen
- Select `%post_type%` or `%custom_field%` from the native available tags to use a post type name or custom field in regular post URLs
- Set an individual URL structure for each supported public custom post type or taxonomy using IDs, slugs or existing custom fields
- Preview regular post, CPT and taxonomy URL structures as you type
- Insert or remove structure tags using buttons next to each input
- Reuse existing field values without creating or editing custom fields
- No custom database tables or arbitrary 404 slug guessing
- Canonical redirects for matched ID routes with outdated secondary identifiers
- Preserve language paths exposed by Polylang for plugin-managed routes

## Use cases

- Blogs: use post IDs to reduce editorial slug management (`/%post_type%/%post_id%/` → `/post/123/`)
- Product catalogs: reuse existing product codes (`/%post_type%/%custom_field%/` → `/product/ABC-123/`)
- CMS migration: preserve legacy source IDs stored in an existing custom field (`/%post_type%/%custom_field%/` → `/article/OLD-1042/`)
- Taxonomy archives: identify categories or tags by ID (`/%taxonomy%/%term_id%/` → `/category/45/`)
- Content catalogs: combine an ID with a readable slug (`/%post_type%/%post_id%-%postname%/` → `/books/123-my-book/`)
- Multilingual sites: use IDs independently of language-specific slugs with Polylang (`/%taxonomy%/%term_id%/` → `/en/category/45/`)

Design URLs independently of titles and language-specific slugs. On an existing site, you can leave the native post structure unchanged and configure only the custom post types or taxonomies you need.

Before changing established URLs, review the impact on inbound links, search traffic, social shares and editorial workflows.

## Getting started

1. Install and activate Slug-Free Permalinks from `Plugins > Add New`.
2. Open `Settings > Permalinks`.
3. For regular posts, use the standard custom structure, such as `/%post_type%/%post_id%/` for IDs or `/%post_type%/%custom_field%/` for custom field values.
4. Enter a structure for each custom post type or taxonomy you want to change and check the live example URL. Leave the others blank to keep their default URLs.
5. If a structure uses `%custom_field%`, choose an existing field name from the suggestions or enter it manually, then select a fallback (ID or slug, labeled with its corresponding tag). Save changes.

For manual installation, upload the `slug-free-permalinks` folder to `/wp-content/plugins/` and activate it.

### Available tags

Slug-Free Permalinks adds two tags to the native regular-post permalink editor: `%post_type%` and `%custom_field%`. The individual CPT and taxonomy fields support the tags listed below.

| Tag | Regular posts | CPT | Taxonomies | Example value |
| --- | --- | --- | --- | --- |
| `%post_type%` | Yes (added) | Yes | — | `post` / `books` |
| `%taxonomy%` | — | — | Yes | `category` |
| `%post_id%` | Yes (native) | Yes | — | `123` |
| `%postname%` | Yes (native) | Yes | — | `my-book` |
| `%term_id%` | — | — | Yes | `45` |
| `%term_slug%` | — | — | Yes | `news` |
| `%custom_field%` | Yes (added) | Yes | Yes | `ABC-123` |

Regular posts retain the other [native WordPress structure tags](https://wordpress.org/documentation/article/customize-permalinks/#structure-tags), such as `%year%`, `%monthnum%` and `%category%`. These additional native tags are not supported in the individual CPT and taxonomy fields.

For regular posts, `%post_type%` is always `post`. For CPTs and taxonomies, the base tags use the registered rewrite slug or the registered name if no slug is specified. For categories and tags, `%taxonomy%` respects the native category and tag base settings. `%custom_field%` uses the configured existing post or term meta value.

### Structure templates

Copy a structure into the corresponding settings field and adapt it to your site.

#### Regular posts

| Use case | Structure | Example URL |
| --- | --- | --- |
| ID | `/%post_type%/%post_id%/` | `/post/123/` |
| Compact ID | `/%post_type%-%post_id%/` | `/post-123/` |
| Custom field identifier | `/%post_type%/%custom_field%/` | `/post/ABC-123/` |
| Year and ID | `/%year%/%post_id%/` | `/2026/123/` |
| ID only (native) | `/%post_id%/` | `/123/` |

#### Custom post types

| Use case | Structure | Example URL |
| --- | --- | --- |
| Book ID | `/%post_type%/%post_id%/` | `/books/123/` |
| Product code (field `_sku`) | `/%post_type%/%custom_field%/` | `/product/ABC-123/` |
| File extension | `/%post_type%/%post_id%.html` | `/books/123.html` |
| Slug | `/%post_type%/%postname%/` | `/books/my-book/` |
| ID and slug | `/%post_type%/%post_id%-%postname%/` | `/books/123-my-book/` |
| Custom URL base | `/catalog/%post_id%/` | `/catalog/123/` |

#### Taxonomies

| Use case | Structure | Example URL |
| --- | --- | --- |
| Category ID | `/%taxonomy%/%term_id%/` | `/category/45/` |
| Compact category ID | `/%taxonomy%-%term_id%/` | `/category-45/` |
| Tag slug | `/%taxonomy%/%term_slug%/` | `/tag/wordpress/` |
| ID and slug | `/%taxonomy%/%term_slug%/%term_id%/` | `/category/news/45/` |
| Term code | `/%taxonomy%/%custom_field%/` | `/product-category/SHIRTS/` |

- **Syntax and limits:** For individual CPT and taxonomy structures, use a URL namespace before the identifier (a base tag or literal prefix) and include one or more distinct identifier tags, each at most once. Separate identifiers with slashes, except ID and slug may share a segment in the exact form `%post_id%-%postname%`, `%postname%-%post_id%`, `%term_id%-%term_slug%` or `%term_slug%-%term_id%`. A missing leading `/` is added when saving. Maximum length is 200 bytes.
- **Precedence and redirects:** ID takes precedence over a custom field, then slug. A matched ID route can redirect outdated secondary identifiers to the canonical URL on ordinary GET or HEAD requests in the same language path (feeds, pagination and previews are excluded). `url_to_postid()` requires the canonical path.
- **Slugs and trailing slashes:** Slug tags use the leaf slug rather than its parent path; ambiguous slugs may return 404. Trailing slashes follow the native WordPress setting; the examples assume matching settings.
- **Live preview and collisions:** Live examples use illustrative values and do not validate the structure. Check existing pages and archives for collisions.

### Avoid unintended changes to other URLs

In the native regular-post permalink structure, prefer starting with a tag, such as `%post_type%`. A literal prefix before the first tag becomes WordPress's shared rewrite prefix (`front`). For example, `/catalog/%post_id%.html` can change author archive URLs from `/author/admin/` to `/catalog/author/admin/`, as well as custom post type and taxonomy URLs that inherit the prefix (`with_front`). Use `/%post_type%/%post_id%.html` to avoid introducing that shared prefix; regular posts expand `%post_type%` to `post`.

Literal prefixes in the plugin's individual CPT and taxonomy structures do not set WordPress's shared rewrite prefix, but may still collide with existing routes. These prefixes are allowed, not required. Check existing URLs when changing a previously established native structure, including when removing a literal prefix.

### Custom field identifiers

The field name suggestions sample up to 100 recent objects of the selected content type and list up to 100 keys. You can enter a name manually if it is not listed. Use a field whose values may be public in URLs. The plugin reads existing values; it does not create or edit custom fields.

Use a single, unique value per post or term within its post type or taxonomy, up to 200 ASCII characters using letters, digits, dots, underscores, tildes or hyphens. A lone dot or two dots are invalid. Missing, invalid or multiple values use the selected fallback; an unsuitable slug falls back to the object ID. Ambiguous identifiers may return 404. Changing a field value can change its URL; previous values are not tracked. For CPT routes that overlap native archive endpoints, reserved feed and pagination identifiers use the configured fallback.

Custom field lookups query post or term metadata directly without custom database tables, so large sites with high-traffic `%custom_field%` routes should measure database query performance before considering optimizations.

### Upgrading from v1

If v1 managed regular post URLs, the first administrative request after upgrading automatically sets the equivalent structure using `%post_type%` and `%post_id%`, and removes the legacy post route. Back up the site before upgrading: WordPress may change author archives and other URLs that inherit the permalink prefix. Check existing URLs after upgrading. Sites without v1 regular post routing keep their native structure. Existing custom post type and taxonomy selections are migrated to equivalent individual structures. The next request refreshes rewrite rules for the new native structure. The v1 redirect for unresolved alternate slash or hyphen formats is no longer available.

## FAQ

**Does the plugin work with pages?**

No. Pages are intentionally excluded to avoid conflicts with common WordPress page structures and existing permalink configurations.

The plugin focuses on regular posts, custom post types, and taxonomies.

---

**Does it redirect every old slug URL?**

No. For regular posts using the plugin's custom permalink tags, unresolved single-segment slug URLs directly under the site or current language home are passed to WordPress's standard current-slug and old-slug redirect mechanisms. Current slugs must match exactly. If another plugin disables WordPress's standard slug guessing or redirects, that restriction is respected. The plugin complements canonical redirects for matched ID routes with outdated secondary identifiers. It does not infer or manage previous permalink structures or identifier histories. Use a dedicated redirect plugin for old URLs that WordPress cannot redirect.

---

**Can a post type and taxonomy share the same slug?**

The settings screen rejects selected content types with identical registered rewrite slugs and conflicting individual structures. Use distinct URL bases to avoid ambiguous routes.

---

**Does it work with Polylang or language-directory URLs such as `/en/`?**

Plugin-managed routes use the language home URL returned by Polylang instead of accepting arbitrary path prefixes.

For example, when Polylang exposes `/en/` as a language path, Slug-Free Permalinks registers `/en/products/123/` and `/en/category/45/` alongside the base routes. Domain-based or query-based language modes continue to use the URL returned by Polylang without inventing an extra path prefix.

---

**How can I deactivate the plugin without changing regular post URLs?**

Regular posts using only standard WordPress tags, such as `%post_id%`, do not require this plugin. Both `%post_type%` and `%custom_field%` require the plugin. Replace `%post_type%` with `post` or choose a native structure before deactivation. A literal prefix may affect other URLs. Custom field values cannot generally be preserved using native tags alone. Check custom post type and taxonomy URLs separately.

## Requirements

- WordPress 6.4 or later
- Tested through WordPress 7.2
- PHP 8.2 or later

These are the supported minimum versions. Older WordPress and PHP releases are outside the support scope.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for development and release workflows.

## Support

Slug-Free Permalinks is completely free to use. If you find it useful, you're welcome to support the project on GitHub Sponsors.

[Support the project on GitHub Sponsors](https://github.com/sponsors/1008k)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
