import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { buildDist, buildReleaseZip, distDir } from '../../scripts/build-dist.mjs';

const expectedTopLevelEntries = [
  'LICENSE',
  'assets',
  'languages',
  'readme.txt',
  'slug-free-permalinks.php',
  'uninstall.php',
];

test('buildDist creates only the distributable plugin files', () => {
  buildDist();

  const entries = fs.readdirSync(distDir).sort();
  assert.deepEqual(entries, expectedTopLevelEntries);

  for (const requiredFile of [
    'slug-free-permalinks.php',
    'readme.txt',
    'uninstall.php',
    'assets/settings.css',
    'assets/settings.js',
  ]) {
    assert.equal(fs.statSync(path.join(distDir, requiredFile)).isFile(), true);
  }

  assert.equal(fs.statSync(path.join(distDir, 'languages')).isDirectory(), true);
});

test('buildReleaseZip creates an actual ZIP archive', () => {
  buildDist();
  const archive = buildReleaseZip();
  try {
    assert.deepEqual(fs.readFileSync(archive).subarray(0, 4), Buffer.from([0x50, 0x4b, 0x03, 0x04]));
  } finally {
    fs.rmSync(archive, { force: true });
  }
});
