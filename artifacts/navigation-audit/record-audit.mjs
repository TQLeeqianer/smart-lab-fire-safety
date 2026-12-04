// Records real walkthroughs of tasks that jump across many pages, on the local SafeLab site.
// Run from the repo root: node artifacts/navigation-audit/record-audit.mjs
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:8000';
const outputDir = path.resolve('artifacts/navigation-audit');
const videoDir = path.join(outputDir, 'video-raw');
const shotDir = path.join(outputDir, 'screens');
await fs.mkdir(videoDir, { recursive: true });
await fs.mkdir(shotDir, { recursive: true });

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, recordVideo: { dir: videoDir, size: { width: 1440, height: 900 } } });
const page = await context.newPage();
const wait = (ms) => page.waitForTimeout(ms);
const visits = [];
page.on('framenavigated', (frame) => { if (frame === page.mainFrame()) visits.push(new URL(frame.url()).pathname); });
let shot = 0;

async function cap(flow, text) {
    await page.evaluate(({ flow, text }) => {
        let badge = document.getElementById('rec-badge');
        if (!badge) {
            badge = document.createElement('div');
            badge.id = 'rec-badge';
            badge.textContent = '真实系统操作 · REAL SYSTEM (localhost:8000)';
            Object.assign(badge.style, { position: 'fixed', top: '14px', right: '18px', zIndex: 2147483647, padding: '7px 12px', borderRadius: '6px', background: '#B3261E', color: '#fff', font: '700 13px "Microsoft YaHei", system-ui, sans-serif', pointerEvents: 'none' });
            document.body.appendChild(badge);
        }
        let bar = document.getElementById('rec-caption');
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'rec-caption';
            Object.assign(bar.style, { position: 'fixed', left: '50%', bottom: '22px', transform: 'translateX(-50%)', zIndex: 2147483647, maxWidth: '1100px', padding: '12px 20px', borderRadius: '10px', background: 'rgba(20,24,28,.88)', color: '#fff', font: '500 19px/1.45 "Microsoft YaHei", system-ui, sans-serif', pointerEvents: 'none', textAlign: 'center' });
            document.body.appendChild(bar);
        }
        bar.innerHTML = `<b style="color:#FFB4A9;margin-right:10px">${flow}</b>${text}`;
    }, { flow, text });
}
async function snap(name) { shot += 1; await page.screenshot({ path: path.join(shotDir, `${String(shot).padStart(2, '0')}-${name}.png`) }); }
async function hi(locator) { await locator.scrollIntoViewIfNeeded(); await locator.evaluate((el) => { el.style.outline = '4px solid #FF3B30'; el.style.outlineOffset = '3px'; }); await wait(900); }
async function click(locator) { await hi(locator); await locator.click(); }
async function settle(ms = 1200) { await page.waitForLoadState('networkidle').catch(() => {}); await wait(ms); }
async function nav(label) { await click(page.locator('nav a', { hasText: label }).first()); await settle(); }

try {
    await page.goto(`${base}/admin/login`);
    await page.locator('#email').fill('admin@smartlab.test');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Log In' }).click();
    await page.waitForURL('**/admin/dashboard');
    await settle();

    // Flow A: an alert comes in, the responder wants to see where the fire spreads (3D).
    let start = visits.length;
    await cap('流程 A', '有火警：值班的人想看火会往哪里蔓延（3D）');
    await nav('Alerts');
    await cap('流程 A', '① Alerts 页：看到警报，但这里没有 “3D” 按钮');
    await snap('a1-alerts');
    await wait(3200);
    await cap('流程 A', '② 只好去 Places 找这栋楼……');
    await nav('Buildings & rooms');
    await snap('a2-places');
    await wait(2000);
    await click(page.locator('.places-card', { hasText: 'Science Block' }).getByRole('link', { name: /Open building/ }));
    await settle(1500);
    await cap('流程 A', '③ 进到 building 页，再点那间 room');
    await click(page.locator('.building-twin-nav button', { hasText: 'Chemical Preparation' }).first());
    await settle(1200);
    await snap('a3-building');
    await wait(2000);
    await cap('流程 A', '④ 再点 “Open room” 才到 3D —— 警报发生时，要跳 4 次页面');
    await click(page.locator('.building-twin-3d-state a', { hasText: 'Open room' }));
    await settle(4000);
    await snap('a4-room-3d');
    await wait(3000);
    const flowA = visits.slice(start);

    // Flow B: a sensor keeps giving false alarms; tune it.
    start = visits.length;
    await cap('流程 B', '某个 sensor 一直误报，想调它的警报门槛');
    await nav('Alerts');
    await cap('流程 B', '① Alerts：看到误报');
    await wait(2000);
    await nav('All sensors');
    await cap('流程 B', '② 去 All sensors 看那个 sensor 的历史读数');
    await snap('b2-sensors');
    await wait(2500);
    await page.locator('nav button, nav summary', { hasText: /More/ }).first().click().catch(() => {});
    await wait(600);
    await nav('Try thresholds');
    await cap('流程 B', '③ 试新门槛要去 “Try thresholds”（藏在 More 里，还被归在 Places 底下）');
    await snap('b3-try-thresholds');
    await wait(3000);
    await nav('Settings');
    await cap('流程 B', '④ 真的要改全系统门槛，又要去 Settings；改单个 sensor 则要回 All sensors 编辑');
    await snap('b4-settings');
    await wait(3500);
    const flowB = visits.slice(start);

    // Flow C: a new staff member should get Telegram alerts while on duty.
    start = visits.length;
    await cap('流程 C', '新同事要在值班时收到 Telegram 警报');
    await nav('People & access');
    await cap('流程 C', '① People：先邀请这个人');
    await snap('c1-people');
    await wait(2500);
    await nav('Duty roster');
    await cap('流程 C', '② Duty roster：排他的班');
    await snap('c2-roster');
    await wait(2500);
    await nav('Notifications');
    await cap('流程 C', '③ Notifications：再把他加成 Telegram 收件人（要填 chat ID）');
    await snap('c3-notifications');
    await wait(2500);
    await nav('Settings');
    await cap('流程 C', '④ Settings：最后在这里测试 Telegram 连线 —— 一件事分在 4 个页面');
    await snap('c4-settings');
    await wait(3500);
    const flowC = visits.slice(start);

    await fs.writeFile(path.join(outputDir, 'visits.json'), JSON.stringify({ flowA, flowB, flowC }, null, 2));
} catch (error) {
    await snap('error');
    console.error('FAILED:', error.message);
    process.exitCode = 1;
} finally {
    const video = page.video();
    await context.close();
    await browser.close();
    if (video) console.log('VIDEO', await video.path());
}
