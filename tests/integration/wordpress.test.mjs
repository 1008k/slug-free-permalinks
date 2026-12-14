import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import { runCLI } from '@wp-playground/cli';

const plugin = '/wordpress/wp-content/plugins/slug-free-permalinks';
const mount = [
  { hostPath: './dist/slug-free-permalinks', vfsPath: plugin },
  { hostPath: './tests/studio', vfsPath: '/wordpress/sfp-smoke' },
];
const activate = { step: 'activatePlugin', pluginPath: plugin + '/slug-free-permalinks.php' };
const php = code => ({ step: 'runPHP', code: '<?php require "/wordpress/wp-load.php"; ' + code });
const script = path => php('require ' + JSON.stringify(path) + ';');

async function withSite(steps, check, mounts = mount) {
  const server = await runCLI({
    command: 'server',
    php: '8.3',
    wp: 'latest',
    mount: mounts,
    login: false,
    internalCookieStore: true,
    blueprint: { login: false, steps },
  });
  try {
    // Establish the Playground session before measuring WordPress redirects.
    const initial = await fetch(new URL('/', server.serverUrl), { redirect: 'manual', signal: AbortSignal.timeout(30_000) });
    console.log('Playground initial response:', initial.status, initial.headers.get('location'), initial.headers.getSetCookie().map(value => value.split('=')[0]));
    await initial.arrayBuffer();
    await check(server);
  } finally {
    await server[Symbol.asyncDispose]();
  }
}

async function request(server, path, status, location, marker) {
  const url = new URL(path, server.serverUrl);
  const response = await fetch(url, { redirect: 'manual', signal: AbortSignal.timeout(30_000) });
  assert.equal(response.status, status, path + ': Location=' + (response.headers.get('location') ?? '(none)') + '; X-Redirect-By=' + (response.headers.get('x-redirect-by') ?? '(none)') + '; cookies=' + response.headers.getSetCookie().map(value => value.split('=')[0]).join(','));
  if (location) {
    const actual = response.headers.get('location');
    assert.ok(actual, path + ': Location header required');
    assert.equal(new URL(actual, url).href, new URL(location, server.serverUrl).href, path);
  }
  const html = await response.text();
  if (marker) assert.ok(html.includes(marker), path + ': expected post content');
}

test('Existing WordPress smoke suite', { timeout: 240_000 }, async () => {
  await withSite([activate, php("require_once '/wordpress/wp-admin/includes/admin.php'; if (!defined('STDERR')) { define('STDERR', fopen('php://stderr', 'w')); } require '/wordpress/sfp-smoke/smoke.php';")], async () => {});
});

test('Fresh installation and HTTP redirects', { timeout: 240_000 }, async () => {
  await withSite([
    activate,
    php("$GLOBALS['wp_rewrite']->set_permalink_structure('/%post_type%-%post_id%/'); flush_rewrite_rules(false);"),
    script('/wordpress/sfp-http/fixtures.php'),
  ], async server => {
    await request(server, '/post-10001/', 200, undefined, 'SFP public fixture');
    await request(server, '/sfp-current/', 301, '/post-10001/');
    await request(server, '/sfp-previous/', 301, '/post-10001/');
    await request(server, '/post-999999/', 404);
    await request(server, '/sfp-curren/', 404);
    await request(server, '/sfp-page/', 200, undefined, 'SFP page fixture');
    await request(server, '/sfp-private/', 404);
    await server.playground.mkdir('/wordpress/wp-content/mu-plugins');
    await server.playground.writeFile('/wordpress/wp-content/mu-plugins/sfp-disable-guess.php',
      "<?php add_filter('do_redirect_guess_404_permalink', '__return_false');");
    await request(server, '/sfp-current/', 404);
  }, [...mount, { hostPath: './tests/integration/fixtures', vfsPath: '/wordpress/sfp-http' }]);
});

test('Upgrade from the published v1 release', { timeout: 240_000 }, async () => {
  const meta = JSON.parse(await readFile('plugin-meta.json', 'utf8'));
  await withSite([
    { step: 'installPlugin', pluginData: { resource: 'url', url: 'https://downloads.wordpress.org/plugin/slug-free-permalinks.1.8.0.zip' }, options: { activate: true } },
    script('/wordpress/sfp-http/legacy.php'),
    php("if (home_url('/post/10001/') !== get_permalink(10001)) { throw new RuntimeException('Legacy URL mismatch: ' . get_permalink(10001)); } flush_rewrite_rules(false);"),
    { step: 'installPlugin', pluginData: { resource: 'vfs', path: '/sfp-dist/slug-free-permalinks-' + meta.version + '.zip' }, ifAlreadyInstalled: 'overwrite', options: { activate: true } },
    php("require_once '/wordpress/wp-admin/includes/admin.php'; require '/wordpress/sfp-http/upgrade.php';"),
  ], async server => {
    await request(server, '/post/10001/', 200, undefined, 'SFP upgrade fixture');
  }, [
    { hostPath: './dist', vfsPath: '/sfp-dist' },
    { hostPath: './tests/integration/fixtures', vfsPath: '/wordpress/sfp-http' },
  ]);
});
