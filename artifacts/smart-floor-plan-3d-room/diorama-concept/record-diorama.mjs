import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const outputDir = '../video/diorama-recording-v2';
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
  viewport: { width: 1600, height: 900 },
  recordVideo: { dir: outputDir, size: { width: 1600, height: 900 } },
});
const page = await context.newPage();
await page.goto('http://127.0.0.1:56893/?record=2', { waitUntil: 'domcontentloaded' });

await page.waitForTimeout(4200);
await page.waitForTimeout(15000);
await page.evaluate(() => {
  window.SafeLabDiorama.stopAuto();
  window.SafeLabDiorama.resetView();
});
await page.waitForTimeout(2200);

const canvas = page.locator('canvas');
const bounds = await canvas.boundingBox();
if (bounds) {
  await page.mouse.move(bounds.x + bounds.width * 0.46, bounds.y + bounds.height * 0.52);
  await page.mouse.down();
  await page.mouse.move(bounds.x + bounds.width * 0.5, bounds.y + bounds.height * 0.48, { steps: 24 });
  await page.mouse.up();
}
await page.waitForTimeout(1800);
await page.evaluate(() => window.SafeLabDiorama.resetView());
await page.waitForTimeout(1200);

await page.evaluate(() => window.SafeLabDiorama.setMode('assets'));
await page.waitForTimeout(2600);
await page.evaluate(() => window.SafeLabDiorama.toggleRoof());
await page.waitForTimeout(2500);
await page.evaluate(() => window.SafeLabDiorama.toggleRoof());
await page.waitForTimeout(1800);
await page.evaluate(() => window.SafeLabDiorama.setMode('risk'));
await page.waitForTimeout(3400);

await page.evaluate(() => window.SafeLabDiorama.orbit());
await page.waitForTimeout(2200);
await page.evaluate(() => window.SafeLabDiorama.resetView());
await page.waitForTimeout(1800);

const video = page.video();
await page.close();
await context.close();
await browser.close();
console.log(await video.path());
