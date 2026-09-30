import { mkdir } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import process from 'node:process';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const baseUrl = process.env.SAFELAB_BASE_URL ?? 'http://127.0.0.1:8000';
const areaId = process.env.SAFELAB_AREA_ID ?? '1';
const email = process.env.SAFELAB_EMAIL ?? 'admin@smartlab.test';
const password = process.env.SAFELAB_PASSWORD ?? 'password';
const outputDir = path.resolve('test-results/incident-command-centre');
const viewports = [
    { name: '1920x1080', width: 1920, height: 1080 },
    { name: '1440x900', width: 1440, height: 900 },
    { name: '1024x768', width: 1024, height: 768 },
    { name: '390x844', width: 390, height: 844 },
];

await mkdir(outputDir, { recursive: true });
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext();
const page = await context.newPage();

try {
    await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'networkidle' });
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await Promise.all([
        page.waitForURL(/\/admin\//),
        page.getByRole('button', { name: 'Log In' }).click(),
    ]);

    const presentationUrl = `${baseUrl}/admin/areas/${areaId}/twin?presentation=1`;
    for (const viewport of viewports) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await page.goto(presentationUrl, { waitUntil: 'networkidle' });
        await page.getByText('Incident Command Centre').first().waitFor();

        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        if (overflow) throw new Error(`Horizontal overflow detected at ${viewport.name}`);

        const stage = page.locator('[data-command-stage]');
        const before = await stage.boundingBox();
        await page.waitForTimeout(2400);
        const after = await stage.boundingBox();
        if (!before || !after) throw new Error(`Command stage missing at ${viewport.name}`);
        for (const key of ['x', 'y', 'width', 'height']) {
            if (Math.abs(before[key] - after[key]) > 0.5) {
                throw new Error(`Stage moved at ${viewport.name}: ${key}`);
            }
        }

        await page.screenshot({
            path: path.join(outputDir, `${viewport.name}.png`),
            fullPage: viewport.width < 761,
        });
    }

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(presentationUrl, { waitUntil: 'networkidle' });
    await page.getByText('Incident Command Centre').first().waitFor();
    const animated = await page.locator('[data-command-stage] *').evaluateAll((elements) => elements
        .map((element) => getComputedStyle(element).animationName)
        .filter((name) => name && name !== 'none'));
    if (animated.length) throw new Error(`Reduced motion still animates: ${[...new Set(animated)].join(', ')}`);

    console.log(`Incident Command Centre visual checks passed for ${viewports.map((item) => item.name).join(', ')}.`);
} finally {
    await browser.close();
}
