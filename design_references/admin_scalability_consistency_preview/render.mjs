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
const artifactDir = join(repoRoot, 'artifacts', 'admin-scalability-consistency');
const indexPath = join(previewDir, 'index.html');
const storyboard = JSON.parse(await readFile(join(previewDir, 'storyboard.json'), 'utf8'));
const edgePath = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';

if (storyboard.length !== 16) throw new Error('Expected exactly sixteen scenes');
if (!existsSync(indexPath)) throw new Error(`Missing preview: ${indexPath}`);

await mkdir(artifactDir, { recursive: true });
const browser = await chromium.launch({
  executablePath: existsSync(edgePath) ? edgePath : chromium.executablePath(),
  headless: true,
});

try {
  const page = await browser.newPage({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1 });
  await page.goto(pathToFileURL(indexPath).href, { waitUntil: 'load' });
  await page.emulateMedia({ reducedMotion: 'reduce' });

  const manifest = [];
  for (const [index, scene] of storyboard.entries()) {
    await page.evaluate((id) => window.showScene(id), scene.id);
    const panel = page.locator(`[data-panel="${scene.id}"]`);
    if ((await panel.count()) !== 1 || !(await panel.isVisible())) throw new Error(`Missing scene: ${scene.id}`);
    if (!(await page.locator('.simulation-banner').isVisible())) throw new Error('Missing simulation banner');
    if ((await page.locator('[data-current-caption]').textContent())?.trim() !== scene.caption) throw new Error(`Caption mismatch: ${scene.id}`);

    const filename = `scene-${String(index + 1).padStart(2, '0')}-${scene.id}.png`;
    await page.screenshot({ path: join(artifactDir, filename), animations: 'disabled' });
    manifest.push(`file '${filename}'`, `duration ${scene.seconds}`);
  }

  await writeFile(join(artifactDir, 'concat.txt'), `${manifest.join('\n')}\n`, 'utf8');
  await writeFile(join(artifactDir, 'render-summary.json'), JSON.stringify({ scenes: 16, width: 1920, height: 1080 }, null, 2), 'utf8');
} finally {
  await browser.close();
}
