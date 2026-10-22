import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const outputDir = path.resolve('artifacts/admin-scalability-consistency');
const videoDir = path.join(outputDir, 'playwright-video');
await fs.mkdir(videoDir, { recursive: true });

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    recordVideo: { dir: videoDir, size: { width: 1440, height: 900 } },
});
const page = await context.newPage();
const video = page.video();

const wait = (milliseconds) => page.waitForTimeout(milliseconds);

async function labelRealSystem() {
    await page.evaluate(() => {
        const label = document.createElement('div');
        label.textContent = 'REAL SYSTEM DEMONSTRATION';
        Object.assign(label.style, {
            position: 'fixed',
            top: '76px',
            right: '24px',
            zIndex: '99999',
            padding: '8px 12px',
            borderRadius: '6px',
            background: '#26323A',
            color: '#FFFFFF',
            borderBottom: '3px solid #B66A3C',
            font: '700 12px Inter, system-ui, sans-serif',
            letterSpacing: '0',
            boxShadow: '0 8px 20px rgba(38, 50, 58, 0.18)',
        });
        document.body.appendChild(label);
    });
}

async function visit(route, settle = 1100) {
    const response = await page.goto(`http://127.0.0.1:8000${route}`);
    if (!response?.ok()) throw new Error(`${route} returned ${response?.status()}`);
    await page.waitForLoadState('networkidle');
    await labelRealSystem();
    await wait(settle);
}

try {
    await page.goto('http://127.0.0.1:8000/admin/login');
    await page.locator('#email').fill('admin@smartlab.test');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Log In' }).click();
    await page.waitForURL('**/admin/dashboard');
    await labelRealSystem();
    await wait(900);

    await visit('/admin/assets');
    await page.getByRole('button', { name: 'Tree' }).click();
    await wait(1600);
    await page.mouse.wheel(0, 420);
    await wait(1000);

    await visit('/admin/duty-roster');
    await page.getByRole('button', { name: 'Month' }).click();
    await wait(1400);
    await page.getByRole('button', { name: 'List' }).click();
    await wait(1200);

    await visit('/admin/sensor-nodes');
    await page.getByRole('button', { name: /Add Sensor/i }).click();
    await wait(1700);
    await page.keyboard.press('Escape');
    await wait(700);

    await visit('/admin/access-requests');
    await page.getByRole('button', { name: 'Pending' }).click();
    await wait(1100);

    await visit('/admin/settings', 1400);
    await page.mouse.wheel(0, 500);
    await wait(1200);

    await visit('/admin/reports', 1400);
} finally {
    await context.close();
    await browser.close();
}

const recordedPath = await video.path();
const finalPath = path.join(outputDir, 'SafeLab_Admin_Scalability_Real_System_Demonstration.webm');
await fs.copyFile(recordedPath, finalPath);
console.log(finalPath);
