import { createRequire } from 'node:module';
import { existsSync } from 'node:fs';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const playwrightRoot = 'C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright';
const { chromium } = require(playwrightRoot);

const previewDir = dirname(fileURLToPath(import.meta.url));
const repoRoot = resolve(previewDir, '..', '..');
const artifactDir = join(repoRoot, 'artifacts', 'building-room-asset-hierarchy');
const indexPath = join(previewDir, 'index.html');
const storyboardPath = join(previewDir, 'storyboard.json');
const edgePath = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';

const storyboard = JSON.parse(await readFile(storyboardPath, 'utf8'));
if (storyboard.length !== 7) throw new Error('Expected exactly seven scenes');
if (!existsSync(indexPath)) throw new Error(`Preview entry point is missing: ${indexPath}`);

await mkdir(artifactDir, { recursive: true });
const browser = await chromium.launch({
  executablePath: existsSync(edgePath) ? edgePath : chromium.executablePath(),
  headless: true,
});

try {
  const page = await browser.newPage({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1 });
  await page.goto(pathToFileURL(indexPath).href, { waitUntil: 'load' });
  await page.emulateMedia({ reducedMotion: 'reduce' });

  const banner = page.locator('.simulation-banner');
  if ((await banner.count()) !== 1 || !(await banner.isVisible())) {
    throw new Error('The permanent design-simulation banner is missing');
  }

  const manifest = [];
  for (const [index, scene] of storyboard.entries()) {
    await page.evaluate((id) => window.showScene(id), scene.id);
    const panel = page.locator(`[data-panel="${scene.id}"]`);
    if ((await panel.count()) !== 1 || !(await panel.isVisible())) {
      throw new Error(`Scene panel is missing or hidden: ${scene.id}`);
    }
    const heading = panel.locator('[data-scene-heading]');
    if ((await heading.count()) !== 1 || !(await heading.isVisible())) {
      throw new Error(`Scene heading is missing: ${scene.id}`);
    }
    const caption = page.locator('[data-current-caption]');
    if ((await caption.textContent())?.trim() !== scene.caption) {
      throw new Error(`Scene caption mismatch: ${scene.id}`);
    }

    const filename = `scene-${String(index + 1).padStart(2, '0')}-${scene.id}.png`;
    const output = join(artifactDir, filename);
    await page.screenshot({ path: output, animations: 'disabled' });
    manifest.push(`file '${filename.replaceAll("'", "'\\''")}'`, `duration ${scene.seconds}`);
  }

  const lastFile = `scene-${String(storyboard.length).padStart(2, '0')}-${storyboard.at(-1).id}.png`;
  manifest.push(`file '${lastFile}'`, 'duration 0.04');
  await writeFile(join(artifactDir, 'concat.txt'), `${manifest.join('\n')}\n`, 'utf8');
  await writeFile(join(artifactDir, 'render-summary.json'), JSON.stringify({ scenes: storyboard.length, width: 1920, height: 1080 }, null, 2), 'utf8');
  console.log(`Rendered ${storyboard.length} scenes to ${artifactDir}`);
} finally {
  await browser.close();
}
