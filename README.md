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
- Choose the default URL, an ID, or a custom field for each supported public custom post type
- Choose the default URL or an ID for each supported public taxonomy
- Use the registered rewrite slug and choose slash or hyphen format for custom post types and taxonomies
- Optionally redirect supported legacy URLs
- Preserve language paths exposed by Polylang for plugin-managed routes

## Getting started

1. Install and activate Slug-Free Permalinks from `Plugins > Add New`.
2. Open `Settings > Permalinks`.
3. For regular posts, use the standard custom structure, such as `/post/%post_id%/` for IDs or `/post/%custom_field%/` for custom field values.
4. For custom fields, enter the existing field name and choose a fallback (ID or slug). For custom post types, select the custom field mode.
5. Select the desired modes for custom post types and taxonomies, choose their shared URL format, and save changes.

For manual installation, upload the `slug-free-permalinks` folder to `/wp-content/plugins/` and activate it.

### Example URLs

| Content | Setting | Example |
| --- | --- | --- |
| Regular post | `/post/%post_id%/` | `/post/123/` |
| Regular post | `/post/%custom_field%/` | `/post/ABC-123/` |
| Custom post type with rewrite slug `products` | Custom field, slash | `/products/ABC-123/` |
| Taxonomy with rewrite slug `category` | ID, hyphen | `/category-45/` |

The examples assume trailing slashes are enabled.

### Custom field identifiers

Use a field whose values may be public in URLs. The plugin reads existing values; it does not create or edit custom fields.

Use a single, unique value per post within its post type, up to 200 ASCII characters using letters, digits, dots, underscores, tildes or hyphens. A lone dot or two dots are invalid. Missing, invalid or multiple values use the selected fallback; an unsuitable slug falls back to the post ID. Ambiguous identifiers may return 404. Changing a field value can change its URL; previous values are not tracked.

### Upgrading from v1

If v1 managed regular post URLs, the first administrative request after upgrading automatically sets the equivalent structure using `%post_type%` and `%post_id%`, and removes the legacy post route. Back up the site before upgrading: WordPress may change author archives and other URLs that inherit the permalink prefix. Check existing URLs after upgrading. Sites without v1 regular post routing keep their native structure.

## FAQ

**Does the plugin work with pages?**

No. Pages are intentionally excluded to avoid conflicts with common WordPress page structures and existing permalink configurations.

The plugin focuses on regular posts, custom post types, and taxonomies.

---

**Does it redirect every old slug URL?**

No. Slug-Free Permalinks intentionally avoids aggressive 404-based slug guessing.

Redirects use content WordPress can resolve and supported exact matches in the alternate slash or hyphen format. Unrelated 404 URLs are not searched. Previous custom field values are not tracked.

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
