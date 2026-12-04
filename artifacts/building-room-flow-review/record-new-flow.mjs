// Records the NEW building -> floor plan -> rooms flow on the local SafeLab site (http://127.0.0.1:8000).
// Run from the repo root: node artifacts/building-room-flow-review/record-new-flow.mjs
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:8000';
const outputDir = path.resolve('artifacts/building-room-flow-review');
const videoDir = path.join(outputDir, 'video-raw-new');
const shotDir = path.join(outputDir, 'screens-new');
const planImage = path.resolve('artifacts/building-room-flow-review/sample-floor-plan.pdf');
await fs.mkdir(videoDir, { recursive: true });
await fs.mkdir(shotDir, { recursive: true });

const building = { code: 'DEMO-ENG', name: 'Engineering Block (Demo)', address: 'Block E' };
// Detection numbers outlines right room, left room, corridor on this plan image.
const outlineRooms = [
    { code: 'L102', name: 'Instrument Lab', type: 'Laboratory' },
    { code: 'L101', name: 'Chemistry Lab', type: 'Laboratory' },
    { code: 'C100', name: 'Corridor', type: 'Other' },
];

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, recordVideo: { dir: videoDir, size: { width: 1440, height: 900 } } });
const page = await context.newPage();
page.on('dialog', (dialog) => dialog.accept());
const wait = (ms) => page.waitForTimeout(ms);
let shot = 0;

async function cap(step, text) {
    await page.evaluate(({ step, text }) => {
        let badge = document.getElementById('rec-badge');
        if (!badge) {
            badge = document.createElement('div');
            badge.id = 'rec-badge';
            badge.textContent = '真实系统操作 · REAL SYSTEM (localhost:8000) · 新流程';
            Object.assign(badge.style, { position: 'fixed', top: '14px', right: '18px', zIndex: 2147483647, padding: '7px 12px', borderRadius: '6px', background: '#B3261E', color: '#fff', font: '700 13px "Microsoft YaHei", system-ui, sans-serif', boxShadow: '0 6px 16px rgba(0,0,0,.25)', pointerEvents: 'none' });
            document.body.appendChild(badge);
        }
        let bar = document.getElementById('rec-caption');
        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'rec-caption';
            Object.assign(bar.style, { position: 'fixed', left: '50%', bottom: '22px', transform: 'translateX(-50%)', zIndex: 2147483647, maxWidth: '1100px', padding: '12px 20px', borderRadius: '10px', background: 'rgba(20,24,28,.88)', color: '#fff', font: '500 19px/1.45 "Microsoft YaHei", system-ui, sans-serif', boxShadow: '0 10px 30px rgba(0,0,0,.3)', pointerEvents: 'none', textAlign: 'center' });
            document.body.appendChild(bar);
        }
        bar.innerHTML = `<b style="color:#9FE3B0;margin-right:10px">步骤 ${step}</b>${text}`;
    }, { step, text });
}
async function snap(name) { shot += 1; await page.screenshot({ path: path.join(shotDir, `${String(shot).padStart(2, '0')}-${name}.png`) }); }
async function hi(locator) { await locator.scrollIntoViewIfNeeded(); await locator.evaluate((el) => { el.style.outline = '4px solid #FF3B30'; el.style.outlineOffset = '3px'; }); await wait(900); }
async function click(locator) { await hi(locator); await locator.click(); }
async function settle(ms = 1200) { await page.waitForLoadState('networkidle').catch(() => {}); await wait(ms); }

try {
    await page.goto(`${base}/admin/login`);
    await page.locator('#email').fill('admin@smartlab.test');
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Log In' }).click();
    await page.waitForURL('**/admin/dashboard');
    await settle();

    await cap('1', '侧边栏点 “Buildings & rooms”');
    await click(page.locator('nav a', { hasText: 'Buildings & rooms' }).first());
    await page.waitForURL('**/admin/places');
    await settle();
    await cap('1', '点 “Add building” —— 表单直接在这一页打开，不再跳去 Operations');
    await click(page.locator('[data-help="add-building"]'));
    await settle(1000);
    await cap('1', '只要填名字、代号、地址，然后 “Create and add rooms”');
    await snap('places-add-building');
    const form = page.locator('[data-places-add-building] form');
    await form.locator('input[wire\\:model="buildingName"]').pressSequentially(building.name, { delay: 30 });
    await form.locator('input[wire\\:model="buildingCode"]').pressSequentially(building.code, { delay: 40 });
    await form.locator('input[wire\\:model="buildingAddress"]').pressSequentially(building.address, { delay: 40 });
    await click(form.getByRole('button', { name: /Create and add rooms/ }));
    await page.waitForURL(/buildings\/\d+\/twin/);
    await settle(1500);
    await cap('2', '自动进入这栋 building 自己的页面：上面是 5 步进度条，下一步按钮就在旁边');
    await snap('building-new');
    await wait(3500);

    await cap('2', '点 “Upload floor plan”（下一步）');
    await click(page.locator('.apple-next-step a.apple-primary-button'));
    await page.waitForURL('**/floor-plans/import');
    await settle();
    await cap('3', '上传 2D 平面图：可以直接选 PDF（例如 AutoCAD 导出的），系统在浏览器里把第 1 页转成图片');
    await page.getByLabel('Floor', { exact: true }).fill('Ground');
    await page.locator('[data-plan-file]').setInputFiles(planImage);
    await page.waitForFunction(() => /ready/.test(document.querySelector('[data-plan-file-status]')?.textContent ?? ''), null, { timeout: 60000 });
    await snap('importer-upload');
    await wait(2500);
    await cap('3', 'PDF 已转好，按 “Analyse floor plan” 让系统找房间轮廓');
    await click(page.getByRole('button', { name: 'Analyse floor plan' }));
    await page.waitForFunction(() => document.querySelectorAll('select[data-room-assignment]').length > 0, null, { timeout: 60000 });
    await settle(2000);
    let count = await page.locator('select[data-room-assignment]').count();
    while (count > outlineRooms.length) {
        await click(page.locator('.floor-importer__review .floor-importer__room-row').last().locator('button[title="Delete boundary"]'));
        await settle(1200);
        count = await page.locator('select[data-room-assignment]').count();
    }
    await cap('4', `系统找到 ${count} 个房间轮廓。这栋楼还没有 room —— 没关系，直接从轮廓新建`);
    await snap('importer-review');
    await wait(3000);

    for (let i = 0; i < count; i += 1) {
        const room = outlineRooms[i];
        const select = page.locator('select[data-room-assignment]').nth(i);
        const id = await select.getAttribute('data-room-assignment');
        await cap('4', `轮廓 ${i + 1}：选 “+ New room from this outline”，填 ${room.code} ${room.name}，按 Create room`);
        await hi(select);
        await select.selectOption('new');
        const roomForm = page.locator(`[data-new-room-form="${id}"]`);
        await roomForm.waitFor();
        await wait(600);
        await roomForm.locator('input').nth(0).pressSequentially(room.code, { delay: 50 });
        await roomForm.locator('input').nth(1).pressSequentially(room.name, { delay: 30 });
        await roomForm.locator('select').selectOption(room.type);
        if (i === 0) await snap('importer-new-room-form');
        await click(roomForm.getByRole('button', { name: 'Create room' }));
        await roomForm.waitFor({ state: 'detached' });
        await settle(900);
    }
    await cap('4', '3 个轮廓都有 room 了，按 “Confirm rooms & build 3D twin”');
    await snap('importer-assigned');
    await click(page.getByRole('button', { name: /Confirm rooms/ }));
    await settle(2000);
    await cap('5', '3D 房间已生成。可以先打开看看，或者回到 building 页继续下一步');
    await snap('importer-complete');
    await wait(3000);

    await click(page.locator('a.floor-importer__secondary', { hasText: building.name }));
    await page.waitForURL(/buildings\/\d+\/twin/);
    await settle(2000);
    await cap('6', '回到 building 页：红色提示直接说明 “还没发布，staff app 看不到这一层”');
    await snap('building-after-plan');
    await wait(4000);

    await cap('7', '放 sensor：在左边点 Chemistry Lab，右边面板就能直接加 sensor，不用跳页');
    await click(page.locator('.building-twin-nav button', { hasText: 'Chemistry Lab' }).first());
    await settle(1200);
    const sensors = page.locator('[data-room-sensors]');
    await sensors.scrollIntoViewIfNeeded();
    await hi(sensors);
    await sensors.locator('input[wire\\:model="newSensorCode"]').pressSequentially('NODE-ENG-01', { delay: 40 });
    await sensors.locator('input[wire\\:model="newSensorLocation"]').pressSequentially('Above the fume hood', { delay: 25 });
    await click(sensors.getByRole('button', { name: /Add sensor/ }));
    await page.locator('.building-twin-placing').waitFor();
    await settle(900);
    await cap('7', '系统给出这个 sensor 的 device key（放进 ESP32 固件），然后提示：在平面图上点它装的位置');
    await snap('building-sensor-added');
    await wait(3500);
    const frame = page.locator('.twin-plan-frame');
    await frame.scrollIntoViewIfNeeded();
    const box = await frame.boundingBox();
    await cap('7', '在 Chemistry Lab 里面点一下（点到别的房间会被拒绝）');
    await wait(1500);
    await page.mouse.click(box.x + box.width * 0.2, box.y + box.height * 0.3);
    await page.locator('.building-twin-placing').waitFor({ state: 'detached' });
    await settle(1200);
    await frame.scrollIntoViewIfNeeded();
    await cap('7', 'Sensor 已放在图上，进度条往下一步走');
    await snap('building-sensor-placed');
    await wait(3500);

    await cap('8', '按红色提示里的 “Publish to staff app”，app 就能看到这一层的 room、sensor 和警报');
    await page.evaluate(() => window.scrollTo(0, 0));
    await click(page.getByRole('button', { name: 'Publish to staff app' }).first());
    await page.locator('[data-draft-plan]').waitFor({ state: 'detached' });
    await settle(1500);
    await page.evaluate(() => window.scrollTo(0, 0));
    await snap('building-published');
    await wait(3500);

    await cap('9', 'Room 清单在同一页下面，“In staff app” 一栏直接说哪个 room app 看得到');
    const rooms = page.locator('#rooms');
    await page.evaluate(() => document.getElementById('rooms').scrollIntoView({ block: 'start' }));
    await wait(800);
    const roomForm = rooms.locator('form');
    await roomForm.locator('input[wire\\:model="areaRoomCode"]').pressSequentially('S103', { delay: 50 });
    await roomForm.locator('input[wire\\:model="areaName"]').pressSequentially('Chemical Store', { delay: 30 });
    await roomForm.locator('select[wire\\:model="areaType"]').selectOption('Storage');
    await click(roomForm.getByRole('button', { name: /Add room/ }));
    await page.locator('#rooms tr', { hasText: 'Chemical Store' }).waitFor();
    await settle(1500);
    await page.evaluate(() => document.getElementById('rooms').scrollIntoView({ block: 'start' }));
    await wait(600);
    await cap('9', '新加的 S103 显示 “No：还没标在平面图上”，点链接去标，标好后 app 才看得到');
    await snap('building-room-added');
    await wait(4500);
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
