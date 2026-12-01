// Records the real building -> rooms -> floor plan -> 3D flow on the local SafeLab site (http://127.0.0.1:8000).
// Run from the repo root: node artifacts/building-room-flow-review/record-building-room-flow.mjs
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'file:///C:/Users/User/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:8000';
const outputDir = path.resolve('artifacts/building-room-flow-review');
const videoDir = path.join(outputDir, 'video-raw');
const shotDir = path.join(outputDir, 'screens');
const planImage = path.resolve('backend/public/images/main-laboratory-floor-plan.png');
await fs.mkdir(videoDir, { recursive: true });
await fs.mkdir(shotDir, { recursive: true });

const building = { code: 'DEMO-ENG', name: 'Engineering Block (Demo)', address: 'Block E' };
const rooms = [
    { code: 'L101', name: 'Chemistry Lab', type: 'Laboratory' },
    { code: 'L102', name: 'Instrument Lab', type: 'Laboratory' },
    { code: 'C100', name: 'Corridor', type: 'Other' },
];

// Detection numbers outlines right room, left room, corridor on this plan image.
const assignOrder = ['Instrument Lab', 'Chemistry Lab', 'Corridor'];

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    recordVideo: { dir: videoDir, size: { width: 1440, height: 900 } },
});
const page = await context.newPage();
page.on('dialog', (dialog) => dialog.accept());
const wait = (ms) => page.waitForTimeout(ms);
let shot = 0;
const steps = [];
const started = Date.now();

async function cap(step, text) {
    steps.push({ at: ((Date.now() - started) / 1000).toFixed(1), step, text });
    await page.evaluate(({ step, text }) => {
        let badge = document.getElementById('rec-badge');
        if (!badge) {
            badge = document.createElement('div');
            badge.id = 'rec-badge';
            badge.textContent = '真实系统操作 · REAL SYSTEM (localhost:8000)';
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
        bar.innerHTML = `<b style="color:#FFB4A9;margin-right:10px">步骤 ${step}</b>${text}`;
    }, { step, text });
}

async function snap(name) {
    shot += 1;
    await page.screenshot({ path: path.join(shotDir, `${String(shot).padStart(2, '0')}-${name}.png`) });
}

async function hi(locator) {
    await locator.scrollIntoViewIfNeeded();
    await locator.evaluate((el) => { el.style.outline = '4px solid #FF3B30'; el.style.outlineOffset = '3px'; });
    await wait(900);
}

async function click(locator) {
    await hi(locator);
    await locator.click();
}

async function settle(ms = 1200) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await wait(ms);
}

try {
    // 1. Login
    await page.goto(`${base}/admin/login`);
    await cap('1', '登录管理后台（admin 测试账号）');
    await page.locator('#email').fill('admin@smartlab.test');
    await page.locator('#password').fill('password');
    await wait(800);
    await page.getByRole('button', { name: 'Log In' }).click();
    await page.waitForURL('**/admin/dashboard');
    await settle();
    await cap('1', '登录后进入 Home');
    await wait(1200);

    // 2. Sidebar -> Buildings & rooms (Places)
    await cap('2', '侧边栏点 “Buildings & rooms” —— 大家会以为 building 和 room 都在这里管理');
    await click(page.locator('nav a', { hasText: 'Buildings & rooms' }).first());
    await page.waitForURL('**/admin/places');
    await settle();
    await cap('2', '这是 Places 页：只能看 building 卡片，这里不能直接新增 building 或 room');
    await snap('places');
    await wait(2000);

    // 3. Add building -> jumps to Operations Management
    await cap('3', '点右上角 “Add building” ……');
    await click(page.locator('a[data-help="add-building"]'));
    await page.waitForURL('**/admin/operations');
    await settle();
    await cap('3', '⚠ 被带到另一页 “Operations Management”（标题、tab 都变了，还混着 Equipment / Maintenance / Recipients）');
    await snap('operations-jump');
    await wait(3200);

    // 4. Fill Add Building
    await cap('4', '在左边 “Add Building” 表单填 building 资料');
    const bForm = page.locator('form[wire\\:submit="saveBuilding"]');
    await hi(bForm);
    await bForm.locator('input[wire\\:model="buildingCode"]').pressSequentially(building.code, { delay: 40 });
    await bForm.locator('input[wire\\:model="buildingName"]').pressSequentially(building.name, { delay: 30 });
    await bForm.locator('input[wire\\:model="buildingAddress"]').pressSequentially(building.address, { delay: 40 });
    await click(bForm.getByRole('button', { name: /Add Building/ }));
    await settle(1500);
    await cap('4', 'Building 建好了，出现在下面的列表里');
    await page.locator('.building-directory article', { hasText: building.name }).scrollIntoViewIfNeeded();
    await snap('building-created');
    await wait(2200);

    // 5. Add rooms (same page, right-hand form)
    const rForm = page.locator('form[wire\\:submit="saveArea"]');
    for (const [i, room] of rooms.entries()) {
        await cap('5', `在右边 “Add Room” 表单逐个加 room（${i + 1}/${rooms.length}）：${room.code} ${room.name} —— 每次都要重新选 building`);
        await rForm.scrollIntoViewIfNeeded();
        await hi(rForm);
        await rForm.locator('select[wire\\:model="buildingId"]').selectOption({ label: building.name });
        await rForm.locator('input[wire\\:model="areaRoomCode"]').fill('');
        await rForm.locator('input[wire\\:model="areaRoomCode"]').pressSequentially(room.code, { delay: 40 });
        await rForm.locator('input[wire\\:model="areaName"]').fill('');
        await rForm.locator('input[wire\\:model="areaName"]').pressSequentially(room.name, { delay: 25 });
        await rForm.locator('select[wire\\:model="areaType"]').selectOption(room.type);
        await rForm.locator('input[wire\\:model="areaFloor"]').fill('Ground');
        await click(rForm.getByRole('button', { name: /Add Room/ }));
        await settle(1300);
    }
    await cap('5', '3 个 room 加好了（全系统所有 building 的 room 混在同一张大表）');
    await page.locator('.room-directory').first().scrollIntoViewIfNeeded();
    await snap('rooms-created');
    await wait(2600);

    // 6. Back to Places -> card says Setting up 0/5, next: upload floor plan
    await cap('6', '要上传平面图，得回到 Places（Operations 页这里没有明显的下一步）');
    await click(page.locator('nav a', { hasText: 'Buildings & rooms' }).first());
    await page.waitForURL('**/admin/places');
    await settle();
    const card = page.locator('.places-card', { hasText: building.name });
    await card.scrollIntoViewIfNeeded();
    await hi(card);
    await cap('6', '新 building 卡片：Setup 0/5，提示 Next: Upload a floor plan');
    await snap('places-card');
    await wait(2600);

    // 7. Importer: upload the 2D plan
    await cap('7', '点卡片上的 “Upload floor plan” → 进入 Import Floor Plan（3D Twin Studio）');
    await click(card.locator('.places-card__next a'));
    await page.waitForURL('**/floor-plans/import');
    await settle();
    await cap('7', '第 1 步 Upload：填楼层，选 2D 平面图（PNG）');
    await snap('importer-upload');
    await wait(1800);
    await page.locator('input[wire\\:model="floorLabel"]').fill('Ground');
    await page.locator('input[type="file"][wire\\:model="planImage"]').setInputFiles(planImage);
    await wait(2500);
    await cap('7', '点 “Analyse floor plan”，系统自动找墙、切出房间轮廓');
    await click(page.getByRole('button', { name: 'Analyse floor plan' }));
    await page.locator('canvas[data-floor-plan-canvas]').waitFor({ timeout: 30000 });
    await settle(1500);
    await page.waitForFunction(() => document.querySelectorAll('select[data-room-assignment]').length > 0, null, { timeout: 60000 });
    await wait(2500);

    // 8. Review: assign each outline to an existing room
    let count = await page.locator('select[data-room-assignment]').count();
    while (count > rooms.length) {
        await cap('8', `检测到 ${count} 个轮廓，多出来的删掉`);
        await click(page.locator('.floor-importer__review .floor-importer__room-row').last().locator('button[title="Delete boundary"]'));
        await settle(1200);
        count = await page.locator('select[data-room-assignment]').count();
    }
    await cap('8', '第 2 步 Review：右边每个轮廓要对应一个“已经存在”的 room —— 所以 room 必须先在别的页面建好');
    await snap('importer-review');
    await wait(2500);
    const selects = page.locator('select[data-room-assignment]');
    for (let i = 0; i < count; i += 1) {
        const sel = selects.nth(i);
        await hi(sel);
        const want = assignOrder[i] ?? rooms[i].name;
        const value = await sel.evaluate((el, name) => [...el.options].find((o) => o.text.includes(name))?.value, want);
        await sel.selectOption(value);
        await wait(700);
    }
    await snap('importer-assigned');
    await cap('8', '点 “Confirm rooms & build 3D twin”');
    await click(page.getByRole('button', { name: /Confirm rooms/ }));
    await settle(2000);
    if (await page.getByRole('button', { name: /Remove .* and save/ }).count()) {
        await click(page.getByRole('button', { name: /Remove .* and save/ }));
        await settle(2000);
    }

    // 9. Complete -> open 3D
    await cap('9', '第 3 步 Build：房间已生成 3D。注意：现在还是 Draft，员工看不到');
    await snap('importer-complete');
    await wait(3000);
    await cap('9', '点 “Open 3D” 看其中一个 room');
    await click(page.locator('.floor-importer__room-row', { hasText: 'Chemistry Lab' }).locator('a.floor-importer__link-button'));
    await page.waitForURL('**/3d');
    await settle(4000);
    await cap('9', 'Room 3D 页面（又是一个新页面，面包屑：Places › building › room）');
    await snap('room-3d');
    await wait(3500);

    // 10. Building twin
    await cap('10', '点面包屑回到 building');
    await click(page.locator('nav[aria-label="Breadcrumb"] a', { hasText: building.name }).first());
    await page.waitForURL('**/twin');
    await settle(2000);
    await cap('10', 'Building twin 页（第 4 种页面）：平面图 + room 列表，顶部提示 Setup 下一步');
    await snap('building-twin');
    await wait(3500);

    // 11. Setup wizard exists but is hidden under More
    await cap('11', '其实还有一个 “New building setup” 向导（藏在侧边栏 More 里），步骤和上面走的路线是分开的');
    await page.goto(`${base}/admin/setup`);
    await settle();
    await cap('11', '其实还有一个 “New building setup” 向导（藏在侧边栏 More 里），步骤和上面走的路线是分开的');
    await snap('setup-index');
    await wait(2500);
    await click(page.locator('a.setup-index__row', { hasText: building.name }).first());
    await page.waitForURL(/buildings\/\d+\/setup/);
    await settle(3000);
    await cap('11', '向导第 1 步写 Floor plan、第 2 步 Mark rooms —— 但实际上 room 要先在 Operations 建好才能 mark');
    await snap('setup-wizard');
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
    await fs.writeFile(path.join(outputDir, 'steps.json'), JSON.stringify(steps, null, 2));
}
