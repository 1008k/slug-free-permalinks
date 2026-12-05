# Slug-Free Permalinks

Japanese: [README-ja.md](README-ja.md)

Plugin page: [English](https://happas.jp/en/slug-free-permalinks/) | [Japanese](https://happas.jp/slug-free-permalinks/)

WordPress.org: [Plugin directory](https://wordpress.org/plugins/slug-free-permalinks/)

Changelog: [English](CHANGELOG.en.md) | [Japanese](CHANGELOG.md)

Slug-Free Permalinks is a WordPress plugin that switches selected post types and taxonomies to ID-based permalinks without using slugs.

## Why This Plugin Exists

WordPress slugs are useful, but in day-to-day operation they can become unnecessary overhead.

This plugin is aimed at sites where:

- editors do not want to think about slugs every time they publish posts or add categories and tags
- multibyte characters can make URLs long and hard to read when they are encoded
- changing a title later should not leave the URL and the content title out of sync

Slug-Free Permalinks switches selected post types and taxonomies to stable ID-based URLs, so permalink management stays simple and less dependent on titles or language-specific slugs.

It is a better fit for new sites, structured-content setups, or projects that are still deciding their permalink policy.

If a site already has a large volume of published content and established slug-based URLs, review the migration impact carefully before enabling it. Existing inbound links, search traffic, social shares, and editorial workflow assumptions may all be affected.

## Features

- Select individual public custom post types with UI support
- Select individual public taxonomies with UI support
- Use each selected type's registered rewrite slug for the ID-based route
- Choose `/post/123/` or `/post-123/`
- Optionally redirect legacy slug and alternate ID-format URLs to the current ID-based permalink
- Preserve Polylang language URLs using the language home URLs Polylang actually exposes
- Flush rewrite rules automatically when settings change

## FAQ

**Does the plugin work with pages?**

No. Pages are intentionally excluded to avoid conflicts with common WordPress page structures and existing permalink configurations.

The plugin focuses on posts, custom post types, and taxonomies where ID-based permalinks are more predictable.

---

**Does it redirect every old slug URL?**

No. Slug-Free Permalinks intentionally avoids aggressive 404-based slug guessing.

Redirects use content that WordPress already resolves. When enabled, unresolved URLs in the other ID format (slash or hyphen) can also redirect to the current format. Existing valid routes take priority; unrelated 404 URLs are not searched.

---

**Why doesn't the plugin attempt slug lookups on every 404?**

Performing slug lookups for every 404 request can introduce unnecessary database queries, especially on large sites or when bots crawl invalid URLs.

Slug-Free Permalinks prioritizes performance and reliability over aggressive URL guessing.

---

**Can a post type and taxonomy share the same slug?**

The settings screen rejects a selection where a post type and taxonomy share the same registered rewrite slug. Using distinct slugs keeps the ID-based routes unambiguous.

---

**Does it work with Polylang or language-directory URLs such as `/en/`?**

Yes. Polylang integration uses the language home URL returned by Polylang instead of accepting arbitrary path prefixes.

For example, when Polylang exposes `/en/` as a language path, Slug-Free Permalinks registers `/en/post/123/` and `/en/category/45/` alongside the base routes. Domain-based or query-based language modes continue to use the URL returned by Polylang without inventing an extra path prefix.

**How can I deactivate the plugin without changing regular post URLs?**

Regular posts use WordPress's native permalink settings. Existing v1 sites with regular post routing enabled retain the legacy route until explicitly migrated. Copy the equivalent custom structure shown in `Settings > Permalinks` and save it first. Then select the migration checkbox and save again. Verify existing URLs before deactivation.

The plugin does not change WordPress permalink settings automatically. Custom post types and taxonomies have their own rewrite settings and need to be checked separately before deactivation.

---

## Requirements

- WordPress 6.4 or later
- Tested through WordPress 7.1
- PHP 8.2 or later

These are the supported minimum versions. Older WordPress and PHP releases are outside the support scope.

## Installation

1. In the WordPress admin screen, go to `Plugins > Add New`.
2. Search for `Slug-Free Permalinks`.
3. Click `Install Now`, then activate the plugin.
4. Go to `Settings > Permalinks` and find the Slug-Free Permalinks section.
5. Choose the permalink format and the target post types or taxonomies.

For manual installation, upload the `slug-free-permalinks` folder to `/wp-content/plugins/` and activate it from the `Plugins` screen.

## Notes

- The settings screen rejects selected post types or taxonomies with identical registered rewrite slugs.
- Only path prefixes exposed by Polylang language home URLs are registered as prefixed ID routes; arbitrary prefixes are not accepted.
- Contributor and release workflow notes are documented in [CONTRIBUTING.md](CONTRIBUTING.md).

## Support

Slug-Free Permalinks is completely free to use. If you find it useful, you're welcome to support the project on GitHub Sponsors.

[Support the project on GitHub Sponsors](https://github.com/sponsors/1008k)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
