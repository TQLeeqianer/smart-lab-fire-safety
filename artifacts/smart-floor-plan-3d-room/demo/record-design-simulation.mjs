import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';
import { pathToFileURL } from 'node:url';
import path from 'node:path';

const root = path.resolve(import.meta.dirname);
const videoDir = path.resolve(root, '../video/v2-recording');
const pageUrl = `${pathToFileURL(path.join(root, 'concept-walkthrough.html')).href}?manual=1`;

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
  viewport: { width: 1600, height: 900 },
  recordVideo: { dir: videoDir, size: { width: 1600, height: 900 } },
});
const page = await context.newPage();
await page.goto(pageUrl, { waitUntil: 'load' });

const durations = await page.evaluate(() => window.SafeLabConcept.durations);
for (let index = 0; index < durations.length; index += 1) {
  await page.evaluate((stage) => window.SafeLabConcept.show(stage), index);
  await page.waitForTimeout(durations[index]);
}

const video = page.video();
await context.close();
await browser.close();
console.log(await video.path());
