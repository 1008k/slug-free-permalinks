import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { mkdtemp, mkdir, copyFile, rm } from 'node:fs/promises';
import { once } from 'node:events';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { test } from 'node:test';
import { getPluginVersion } from '../../scripts/build-dist.mjs';

const root = process.cwd();
const archive = path.join(root, 'dist', 'slug-free-permalinks-' + getPluginVersion() + '.zip');
const fixtures = path.join(root, 'tests/integration/fixtures');
const baseUrl = 'http://127.0.0.1:9400';
const dbHost = process.env.WP_TEST_DB_HOST;
assert.ok(dbHost, 'Set WP_TEST_DB_HOST to an isolated MySQL test database server.');

async function withSite(prefix, check) {
  const site = await mkdtemp(path.join(tmpdir(), 'sfp-wp-'));
  let server;
  const wp = (...args) => execFileSync('wp', ['--path=' + site, ...args], {
    stdio: 'inherit', timeout: 120_000,
  });
  const php = code => execFileSync('php', ['-r', 'require "wp-load.php"; require_once "wp-admin/includes/admin.php"; ' + code], {
    cwd: site, stdio: 'inherit', timeout: 60_000,
  });
  const script = file => php('require ' + JSON.stringify(file) + ';');
  try {
    wp('core', 'download');
    wp('config', 'create', '--dbname=wordpress', '--dbuser=wordpress', '--dbpass=integration', '--dbhost=' + dbHost, '--dbprefix=' + prefix + '_');
    wp('core', 'install', '--url=' + baseUrl, '--title=SFP integration', '--admin_user=integration', '--admin_password=integration-test-only', '--admin_email=integration@example.test', '--skip-email');
    server = spawn('php', ['-S', '127.0.0.1:9400', '-t', site, path.join(root, 'tests/integration/router.php')], { cwd: site, stdio: 'inherit' });
    for (let attempt = 0; ; attempt++) {
      try {
        const response = await fetch(baseUrl, { signal: AbortSignal.timeout(1000) });
        await response.arrayBuffer();
        assert.equal(response.status, 200);
        break;
      } catch (error) {
        if (attempt >= 30 || server.exitCode !== null) throw error;
        await delay(250);
      }
    }
    await check({ wp, php, script, site });
  } finally {
    if (server && server.exitCode === null && server.signalCode === null) {
      const exited = once(server, 'exit');
      server.kill();
      await exited;
    }
    await rm(site, { recursive: true, force: true });
  }
}

async function request(route, status, location, marker) {
  const url = new URL(route, baseUrl);
  const response = await fetch(url, { redirect: 'manual', signal: AbortSignal.timeout(30_000) });
  assert.equal(response.status, status, route + ': Location=' + (response.headers.get('location') ?? '(none)'));
  if (location) {
    const actual = response.headers.get('location');
    assert.ok(actual, route + ': Location header required');
    assert.equal(new URL(actual, url).href, new URL(location, baseUrl).href, route);
  }
  const html = await response.text();
  if (marker) assert.ok(html.includes(marker), route + ': expected post content');
}

test('Settings normalization and validation', { timeout: 240_000 }, async () => {
  await withSite('smoke', ({ wp, script }) => {
    wp('plugin', 'install', archive, '--activate');
    wp('rewrite', 'structure', '/%postname%/');
    script(path.join(root, 'tests/integration/settings.php'));
  });
});

test('Fresh installation and HTTP redirects', { timeout: 240_000 }, async () => {
  await withSite('fresh', async ({ wp, php, script, site }) => {
    wp('plugin', 'install', archive, '--activate');
    wp('rewrite', 'structure', '/%post_type%-%post_id%/');
    script(path.join(fixtures, 'fixtures.php'));
    await request('/post-10001/', 200, undefined, 'SFP public fixture');
    await request('/sfp-current/', 301, '/post-10001/');
    await request('/sfp-previous/', 301, '/post-10001/');
    await request('/post-999999/', 404);
    await request('/sfp-curren/', 404);
    await request('/unrelated/sfp-current/', 404);
    await request('/sfp-current/?utm_source=fixture', 301, '/post-10001/?utm_source=fixture');
    await request('/post-10001/?utm_source=fixture', 200, undefined, 'SFP public fixture');
    await request('/sfp-page/', 200, undefined, 'SFP page fixture');
    await request('/sfp-private/', 404);
    script(path.join(fixtures, 'attachment-collisions.php'));
    const attachmentId = execFileSync('wp', ['--path=' + site, 'post', 'list', '--post_type=attachment', '--name=sfp-collision', '--post_status=inherit', '--field=ID'], { encoding: 'utf8', timeout: 60_000 }).trim();
    assert.match(attachmentId, /^\d+$/);
    await request('/?attachment_id=' + attachmentId, 301, '/wp-content/uploads/sfp-collision.png');
    php("if (10105 !== url_to_postid(get_permalink(10105))) { throw new RuntimeException('Collision post reverse lookup failed.'); }");
    await request('/sfp-collision/', 301, '/post-10105/');
    await request('/sfp-collision/?utm_source=fixture', 301, '/post-10105/?utm_source=fixture');
    await request('/sfp-collision/?utm_campaign=spring%20sale&ref=a%26b', 301, '/post-10105/?utm_campaign=spring%20sale&ref=a%26b');
    await request('/sfp-collision/?ref=a%2Bb&label=%E6%97%A5%E6%9C%AC', 301, '/post-10105/?ref=a%2Bb&label=%E6%97%A5%E6%9C%AC');
    await request('/sfp-attachment-only/', 301, '/wp-content/uploads/sfp-attachment-only.png');
    await request('/sfp-private-collision/', 301, '/wp-content/uploads/sfp-private-collision.png');
    await request('/sfp-page-collision/', 200, undefined, 'SFP collision page');
    php("update_option('wp_attachment_pages_enabled', 1);");
    await request('/sfp-collision/', 200);
    php("update_option('wp_attachment_pages_enabled', 0);");

    php("if (!is_dir(WPMU_PLUGIN_DIR)) { mkdir(WPMU_PLUGIN_DIR); } file_put_contents(WPMU_PLUGIN_DIR . '/sfp-disable-guess.php', \"<?php add_filter('do_redirect_guess_404_permalink', '__return_false');\");");
    await request('/sfp-current/', 404);
    await request('/sfp-collision/', 301, '/post-10105/');
    php("file_put_contents(WPMU_PLUGIN_DIR . '/sfp-disable-guess.php', \"<?php remove_action('template_redirect', 'redirect_canonical');\");");
    await request('/sfp-collision/', 200);
    php("file_put_contents(WPMU_PLUGIN_DIR . '/sfp-disable-guess.php', \"<?php add_action('template_redirect', function () { if (is_attachment()) { wp_redirect(home_url('/'), 302); exit; } }, 1);\");");
    await request('/sfp-collision/', 301, '/post-10105/');
    await request('/sfp-attachment-only/', 302, '/');
  });
});

for (const [format, separator] of [['slash', '/'], ['hyphen', '-']]) {
test('Upgrade from the published v1 release (' + format + ')', { timeout: 240_000 }, async () => {
  await withSite('upgrade_' + format, async ({ wp, php, script }) => {
    wp('plugin', 'install', 'slug-free-permalinks', '--version=1.8.0', '--activate');
    script(path.join(fixtures, 'legacy.php'));
    if (format === 'hyphen') {
      php("$settings = get_option('ptid_permalink_settings'); $settings['structure'] = 'hyphen'; update_option('ptid_permalink_settings', $settings);");
    }
    const route = '/post' + separator + '10001/';
    php("if (home_url(" + JSON.stringify(route) + ") !== get_permalink(10001)) { throw new RuntimeException('Legacy URL mismatch: ' . get_permalink(10001)); } flush_rewrite_rules(false);");
    await request(route, 200, undefined, 'SFP upgrade fixture');
    wp('plugin', 'install', archive, '--force');
    php("$expected_structure = " + JSON.stringify('/%post_type%' + separator + '%post_id%/') + "; $expected_route = " + JSON.stringify(route) + "; require " + JSON.stringify(path.join(fixtures, 'upgrade.php')) + ";");
    try {
      await request(route, 200, undefined, 'SFP upgrade fixture');
    } catch (error) {
      php("$path = trim(" + JSON.stringify(route) + ", '/'); foreach ((array) get_option('rewrite_rules') as $regex => $query) { if (preg_match('#^' . str_replace('#', '\\\\#', $regex) . '#', $path)) { echo $regex . ' => ' . $query . PHP_EOL; } }");
      throw error;
    }
    php("if (10001 !== url_to_postid(home_url(" + JSON.stringify(route) + "))) { throw new RuntimeException('Migrated native URL must resolve to the same post.'); }");
  });
});
}

test('Custom field route in a fresh WordPress request', { timeout: 240_000 }, async () => {
  await withSite('custom', async ({ wp, php, script, site }) => {
    wp('plugin', 'install', archive, '--activate');
    const mu = path.join(site, 'wp-content/mu-plugins');
    await mkdir(mu, { recursive: true });
    await copyFile(path.join(fixtures, 'custom-post-type.php'), path.join(mu, 'sfp-custom-post-type.php'));
    wp('rewrite', 'structure', '/entry/%custom_field%.html');
    script(path.join(fixtures, 'custom.php'));
    wp('rewrite', 'flush');
    php("if (10001 !== url_to_postid(get_permalink(10001))) { throw new RuntimeException('Fresh CPT lookup failed: ' . get_permalink(10001)); }");
    await request('/books/archive/abc-10001', 200, undefined, 'SFP custom route content');
    await request('/entry/00010002.html', 200, undefined, 'SFP native route content');
    php("if (10002 !== url_to_postid(get_permalink(10002))) { throw new RuntimeException('Native custom lookup failed'); }");
    php("update_post_meta(10001, '_sfp_identifier', 'unsafe/value');");
    await request('/books/archive/10001', 200, undefined, 'SFP custom route content');
    php("update_post_meta(10001, '_sfp_identifier', 'abc-10001'); add_post_meta(10001, '_sfp_identifier', 'duplicate');");
    await request('/books/archive/10001', 200, undefined, 'SFP custom route content');
    wp('rewrite', 'structure', '/%postname%/');
    php("delete_post_meta(10001, '_sfp_identifier'); update_post_meta(10001, '_sfp_identifier', 'rss2');");
    await request('/books/archive/10001/', 200, undefined, 'SFP custom route content');
    php("if (str_contains(get_permalink(10001), '/rss2')) { throw new RuntimeException('Reserved archive identifier used'); }");
    await request('/books/archive/rss2/', 200, undefined, '<rss');

  });
});

test('Post and taxonomy ID routes and endpoints', { timeout: 240_000 }, async () => {
  await withSite('routes', async ({ wp, php, script, site }) => {
    wp('plugin', 'install', archive, '--activate');
    const mu = path.join(site, 'wp-content/mu-plugins');
    await mkdir(mu, { recursive: true });
    await copyFile(path.join(fixtures, 'content-types.php'), path.join(mu, 'sfp-content-types.php'));
    wp('rewrite', 'structure', '/%postname%/');
    script(path.join(fixtures, 'routes.php'));
    php("update_option('ptid_permalink_settings', ['post_structures' => ['smoke_book' => '/catalog/%post_id%.html'], 'term_structures' => ['smoke_genre' => '/subjects/%term_id%']]);");
    wp('rewrite', 'flush');
    script(path.join(root, 'tests/integration/routes.php'));
    await request('/catalog/10002.html/', 200, undefined, 'SFP book content');
    await request('/catalog/10001.html/', 404);
    php("update_option('ptid_permalink_settings', ['post_structures' => ['smoke_book' => '/catalog/%post_id%-%postname%'], 'term_structures' => ['smoke_genre' => '/subjects/%term_id%-%term_slug%']]);");
    wp('rewrite', 'flush');
    const termId = execFileSync('wp', ['--path=' + site, 'option', 'get', 'sfp_test_term_id'], { encoding: 'utf8', timeout: 60_000 }).trim();
    assert.match(termId, /^\d+$/);
    await request('/catalog/10002-sfp-book/', 200, undefined, 'SFP book content');
    await request('/catalog/10002-old-slug/?utm_campaign=spring%20sale&ref=a%26b', 301, '/catalog/10002-sfp-book/?utm_campaign=spring%20sale&ref=a%26b');
    await request('/subjects/' + termId + '-old-genre/?utm_campaign=spring%20sale&ref=a%26b', 301, '/subjects/' + termId + '-sfp-genre/?utm_campaign=spring%20sale&ref=a%26b');
  });
});

test('Language prefix routing and redirects with Polylang API stubs', { timeout: 240_000 }, async () => {
  await withSite('polylang', async ({ wp, php, script, site }) => {
    wp('plugin', 'install', archive, '--activate');
    const mu = path.join(site, 'wp-content/mu-plugins');
    await mkdir(mu, { recursive: true });
    await copyFile(path.join(fixtures, 'content-types.php'), path.join(mu, 'sfp-content-types.php'));
    await copyFile(path.join(fixtures, 'polylang-stub.php'), path.join(mu, 'sfp-polylang-stub.php'));
    wp('rewrite', 'structure', '/%postname%/');
    script(path.join(fixtures, 'routes.php'));
    php("update_option('ptid_permalink_settings', ['post_structures' => ['smoke_book' => '/catalog/%post_id%-%postname%'], 'term_structures' => ['smoke_genre' => '/subjects/%term_id%-%term_slug%']]);");
    wp('rewrite', 'flush');
    const termId = execFileSync('wp', ['--path=' + site, 'option', 'get', 'sfp_test_term_id'], { encoding: 'utf8', timeout: 60_000 }).trim();
    assert.match(termId, /^\d+$/);
    await request('/en/catalog/10002-sfp-book/', 200, undefined, 'SFP book content');
    await request('/en/catalog/10002-old-slug/?ref=a%26b', 301, '/en/catalog/10002-sfp-book/?ref=a%26b');
    await request('/catalog/10002-old-slug/', 404);
    await request('/en/subjects/' + termId + '-old-genre/', 301, '/en/subjects/' + termId + '-sfp-genre/');
  });
});
