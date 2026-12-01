// Records the NEW building -> floor plan -> rooms flow on the local SafeLab site (http://127.0.0.1:8000).
// Run from the repo root: node artifacts/building-room-flow-review/record-new-flow.mjs
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:8000';
const outputDir = path.resolve('artifacts/building-room-flow-review');
const videoDir = path.join(outputDir, 'video-raw-new');
const shotDir = path.join(outputDir, 'screens-new');
const planImage = path.resolve('backend/public/images/main-laboratory-floor-plan.png');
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
    await cap('3', '上传 2D 平面图：填楼层，选图片，按 “Analyse floor plan”');
    await page.locator('input[wire\\:model="floorLabel"]').fill('Ground');
    await page.locator('input[type="file"][wire\\:model="planImage"]').setInputFiles(planImage);
    await snap('importer-upload');
    await wait(2200);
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
    await cap('6', '回到 building 页：进度到了第 3 步（放 sensor），平面图上 3 个 room 都标好了');
    await snap('building-after-plan');
    await wait(3500);

    await cap('6', 'Room 清单也在同一页下面：可以加 room、改名、删除，不用再选 building');
    const rooms = page.locator('#rooms');
    await page.evaluate(() => document.getElementById('rooms').scrollIntoView({ block: 'start' }));
    await wait(800);
    await snap('building-rooms');
    await wait(3500);
    await cap('6', '例如再加一间储藏室 S103（楼层自动带 Ground）');
    const roomForm = rooms.locator('form');
    await roomForm.locator('input[wire\\:model="areaRoomCode"]').pressSequentially('S103', { delay: 50 });
    await roomForm.locator('input[wire\\:model="areaName"]').pressSequentially('Chemical Store', { delay: 30 });
    await roomForm.locator('select[wire\\:model="areaType"]').selectOption('Storage');
    await click(roomForm.getByRole('button', { name: /Add room/ }));
    await page.locator('#rooms tr', { hasText: 'Chemical Store' }).waitFor();
    await settle(1500);
    await page.evaluate(() => document.getElementById('rooms').scrollIntoView({ block: 'start' }));
    await wait(600);
    await cap('6', '新 room 出现在清单，“On plan” 那栏提示还没标在平面图上，点 “Mark on plan” 就能去标');
    await snap('building-room-added');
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
