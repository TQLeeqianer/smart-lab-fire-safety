// Records the fixes from the logic and usability review on the real local SafeLab site.
// Run from the repo root: node artifacts/navigation-audit/record-fixes.mjs
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:8000';
const outputDir = path.resolve('artifacts/navigation-audit');
const videoDir = path.join(outputDir, 'video-fixes-raw');
const shotDir = path.join(outputDir, 'screens-fixes');
await fs.mkdir(videoDir, { recursive: true });
await fs.mkdir(shotDir, { recursive: true });

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, recordVideo: { dir: videoDir, size: { width: 1440, height: 900 } } });
const page = await context.newPage();
page.on('dialog', (dialog) => dialog.dismiss());
const wait = (ms) => page.waitForTimeout(ms);
let shot = 0;

async function cap(tag, text) {
    await page.evaluate(({ tag, text }) => {
        let badge = document.getElementById('rec-badge');
        if (!badge) {
            badge = document.createElement('div');
            badge.id = 'rec-badge';
            badge.textContent = '真实系统操作 · REAL SYSTEM (localhost:8000) · 改好后';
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
        bar.innerHTML = `<b style="color:#9FE3B0;margin-right:10px">${tag}</b>${text}`;
    }, { tag, text });
}
async function snap(name) { shot += 1; await page.screenshot({ path: path.join(shotDir, `${String(shot).padStart(2, '0')}-${name}.png`) }); }
async function hi(locator) { await locator.scrollIntoViewIfNeeded(); await locator.evaluate((el) => { el.style.outline = '4px solid #FF3B30'; el.style.outlineOffset = '3px'; }); await wait(900); }
async function click(locator) { await hi(locator); await locator.click(); }
async function settle(ms = 1500) { await page.waitForLoadState('networkidle').catch(() => {}); await wait(ms); }
async function go(route) { await page.goto(base + route); await settle(); }

try {
    await go('/admin/login');
    await page.locator('#email').fill('admin@smartlab.test');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Log In' }).click();
    await page.waitForURL('**/admin/dashboard');
    await settle(2000);

    await cap('侧边栏', 'All equipment、Drills、Roll call 拿出 More；Repairs、Fire safety checks 归到 Places');
    await hi(page.locator('nav.apple-sidebar-nav'));
    await snap('sidebar');
    await wait(3500);

    await cap('L2 + L5', 'Home：没人值班时写明警报发去哪里；sensor 数字只算在用的，和 All sensors 一致');
    const duty = page.locator('.duty-fallback').first();
    if (await duty.count()) await hi(duty);
    await snap('home');
    await wait(4000);

    await go('/admin/alerts');
    const first = page.locator('.apple-alert-card, [wire\\:click^="selectAlert"]').first();
    if (await first.count()) {
        await click(first);
        await settle(2000);
        await cap('L2 + J1', '警报：没人值班时进度写"Default chat notified"，时间线写明发到哪里；上方一个醒目的 "Open room in 3D"');
        const button = page.locator('[data-alert-open-3d]');
        if (await button.count()) await hi(button);
        await snap('alert');
        await wait(3500);
        const timeline = page.locator('text=Telegram alert sent to').first();
        if (await timeline.count()) { await timeline.scrollIntoViewIfNeeded(); await hi(timeline); await snap('alert-timeline'); await wait(3500); }
        if (await button.count()) {
            await click(button);
            await settle(4000);
            await cap('J2', '一键到 3D 房间；三个房间页面上方都有同样的分页：3D room / Floor map & replays / Edit layout');
            await hi(page.locator('[data-room-views]').first());
            await snap('room-3d-tabs');
            await wait(4000);
        }
    }

    await go('/admin/sensor-nodes');
    await cap('L1 + J3', 'All sensors：系统门槛和"用自己门槛的 sensor"放在一起，NODE-001 用的是 800，可一键改回系统门槛');
    await hi(page.locator('#alarm-levels'));
    await snap('alarm-levels');
    await wait(4500);
    const cards = page.locator('.apple-node-grid');
    await cards.scrollIntoViewIfNeeded();
    await cap('L4 + L6', '每张卡片写出实际门槛；停用的 sensor 显示 Deactivated，不再显示旧的 55 °C');
    await snap('sensor-cards');
    await wait(4500);

    await go('/admin/places');
    await click(page.locator('.places-card', { hasText: 'Engineering Block' }).getByRole('link', { name: /Open building/ }));
    await settle(2000);
    await cap('L3', 'Building 页：集合点变成设定步骤之一，直接在这里填');
    await hi(page.locator('#assembly'));
    await snap('assembly');
    await wait(4000);
    await click(page.locator('.building-twin-nav button', { hasText: 'Chemistry Lab' }).first());
    await settle(1500);
    const equipment = page.locator('[data-room-equipment]');
    await equipment.scrollIntoViewIfNeeded();
    await cap('O1', 'Room 面板直接加设备，加完点平面图放位置；sensor 自动用这间房的');
    await hi(equipment);
    await snap('equipment-panel');
    await wait(4500);

    await go('/admin/assets');
    await cap('L7', 'All equipment：设备显示自己的状态"In use"，sensor 有火警另外标出，不再全部变 Critical');
    await snap('equipment-status');
    await wait(4000);

    await go('/admin/drills');
    await cap('O4', 'Drills：网站也能计划、准备、开始演练；演练时间目标放在这一页');
    await hi(page.getByRole('button', { name: /Plan a drill/ }));
    await snap('drills');
    await wait(3500);

    await go('/admin/settings');
    await cap('O3 + O5', 'Settings：门槛、演练目标搬回各自页面；拿掉 "PLANNED" 和误导的 "Not configured"');
    await snap('settings');
    await wait(4000);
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
