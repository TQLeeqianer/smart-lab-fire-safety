// Visits every admin page as a given user and saves a full-page screenshot plus the page's headings,
// tabs, buttons and form labels, so the pages can be reviewed side by side.
// Run from the repo root: node artifacts/navigation-audit/crawl-pages.mjs admin|duty
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const who = process.argv[2] ?? 'admin';
const base = 'http://127.0.0.1:8000';
const outDir = path.resolve(`artifacts/navigation-audit/crawl-${who}`);
await fs.mkdir(outDir, { recursive: true });

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto(`${base}/admin/login`);
await page.locator('#email').fill(`${who}@smartlab.test`);
await page.locator('#password').fill('password');
await page.getByRole('button', { name: 'Log In' }).click();
await page.waitForLoadState('networkidle');

// Open "More" so every menu item is listed.
await page.locator('nav button, nav summary', { hasText: /More/ }).first().click().catch(() => {});
await page.waitForTimeout(500);
const links = await page.$$eval('nav a[href*="/admin/"]', (as) => [...new Map(as.map((a) => [a.getAttribute('href'), a.textContent.trim().replace(/\s+/g, ' ')])).entries()]);
const report = [];
let i = 0;
for (const [href, label] of links) {
    i += 1;
    const url = href.startsWith('http') ? href : base + href;
    const response = await page.goto(url).catch(() => null);
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(1200);
    const info = await page.evaluate(() => {
        const text = (el) => el.textContent.trim().replace(/\s+/g, ' ');
        const main = document.querySelector('main, .apple-admin-content') ?? document.body;
        return {
            title: [...main.querySelectorAll('h1')].map(text).slice(0, 2),
            sections: [...main.querySelectorAll('h2, h3')].map(text).filter(Boolean).slice(0, 25),
            tabs: [...main.querySelectorAll('[role=tab], .apple-filter-button, nav[aria-label*=sections] a')].map(text).filter(Boolean).slice(0, 15),
            buttons: [...main.querySelectorAll('button, a.apple-primary-button, a.apple-secondary-button')].map(text).filter((t) => t && t.length < 40).slice(0, 40),
            labels: [...main.querySelectorAll('label')].map((l) => text(l).slice(0, 50)).filter(Boolean).slice(0, 40),
            empty: [...main.querySelectorAll('.apple-empty-state, .apple-next-step')].map(text).slice(0, 5),
            height: document.documentElement.scrollHeight,
        };
    });
    const file = `${String(i).padStart(2, '0')}-${label.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}.png`;
    await page.screenshot({ path: path.join(outDir, file), fullPage: true });
    report.push({ label, href, status: response?.status(), file, ...info });
}
await fs.writeFile(path.join(outDir, 'pages.json'), JSON.stringify(report, null, 2));
console.log(report.map((r) => `${r.status} ${r.label} (${r.href}) h=${r.height}`).join('\n'));
await browser.close();
