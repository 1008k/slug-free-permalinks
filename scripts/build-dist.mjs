import fs from 'node:fs';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { loadMetadata, syncMetadata } from './sync-meta.mjs';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');
const pluginSlug = 'slug-free-permalinks';
const distRootDir = path.join(rootDir, 'dist');
const distDir = path.join(distRootDir, pluginSlug);

const filesToCopy = [
  'LICENSE',
  'readme.txt',
  'slug-free-permalinks.php',
  'uninstall.php',
];

const directoriesToCopy = ['languages', 'assets'];

export function getPluginVersion() {
  return loadMetadata().version;
}

export function buildDist() {
  syncMetadata();
  fs.rmSync(distDir, { recursive: true, force: true });
  fs.mkdirSync(distDir, { recursive: true });

  for (const relativePath of filesToCopy) {
    fs.copyFileSync(
      path.join(rootDir, relativePath),
      path.join(distDir, relativePath)
    );
  }

  for (const relativePath of directoriesToCopy) {
    fs.cpSync(
      path.join(rootDir, relativePath),
      path.join(distDir, relativePath),
      { recursive: true }
    );
  }

  return distDir;
}

export function buildReleaseZip() {
  const version = getPluginVersion();
  const zipFileName = `${pluginSlug}-${version}.zip`;
  const zipFilePath = path.join(distRootDir, zipFileName);

  fs.rmSync(zipFilePath, { force: true });

  // Windows ships bsdtar with ZIP support; GNU tar on Linux writes tar archives.
  const windows = process.platform === 'win32';
  const result = spawnSync(
    windows ? 'tar' : 'zip',
    windows ? ['-a', '-cf', zipFileName, pluginSlug] : ['-q', '-r', zipFileName, pluginSlug],
    {
      cwd: distRootDir,
      stdio: 'inherit',
    }
  );

  if (result.error) {
    throw result.error;
  }

  if (result.status !== 0) {
    throw new Error(`ZIP creation failed with exit code ${result.status}`);
  }

  const signature = fs.readFileSync(zipFilePath).subarray(0, 4);
  if (!signature.equals(Buffer.from([0x50, 0x4b, 0x03, 0x04]))) {
    fs.rmSync(zipFilePath, { force: true });
    throw new Error('Release archive is not a ZIP file.');
  }

  return zipFilePath;
}

const isDirectRun =
  process.argv[1] && path.resolve(process.argv[1]) === __filename;

if (isDirectRun) {
  const shouldZip = process.argv.includes('--zip');

  buildDist();
  console.log(`Built ${path.relative(rootDir, distDir)}`);

  if (shouldZip) {
    const zipFilePath = buildReleaseZip();
    console.log(`Built ${path.relative(rootDir, zipFilePath)}`);
  }
}

export { pluginSlug, distDir, distRootDir };
