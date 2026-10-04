import { mkdir } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { execFile as execFileCallback } from 'node:child_process';
import path from 'node:path';
import process from 'node:process';
import { promisify } from 'node:util';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const execFile = promisify(execFileCallback);

const baseUrl = process.env.SAFELAB_BASE_URL ?? 'http://127.0.0.1:8000';
const email = process.env.SAFELAB_EMAIL ?? 'admin@smartlab.test';
const password = process.env.SAFELAB_PASSWORD ?? 'password';
const outputDir = path.resolve('test-results/incident-replay-theatre');
const viewports = [
    { name: '1920x1080', width: 1920, height: 1080 },
    { name: '1440x900', width: 1440, height: 900 },
    { name: '1024x768', width: 1024, height: 768 },
];

const headers = (token) => ({ Accept: 'application/json', Authorization: `Bearer ${token}` });
const artisan = async (code) => {
    const { stdout } = await execFile('C:\\xampp\\php\\php.exe', ['artisan', 'tinker', '--execute', code], { cwd: process.cwd() });
    return stdout.trim();
};
const operationalCounts = async () => JSON.parse(await artisan("echo json_encode(collect(['alert_events','sensor_readings','notification_logs','alert_asset_snapshots','sensor_health_events','alert_acknowledgements','activity_logs'])->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]));"));

await mkdir(outputDir, { recursive: true });
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await context.newPage();

try {
    await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'networkidle' });
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await Promise.all([page.waitForURL(/\/admin\//), page.getByRole('button', { name: 'Log In' }).click()]);

    const apiLogin = await page.request.post(`${baseUrl}/api/login`, {
        data: { email, password }, headers: { Accept: 'application/json' },
    });
    if (!apiLogin.ok()) throw new Error(`API login failed (${apiLogin.status()})`);
    const token = (await apiLogin.json()).token;

    const simulator = await context.newPage();
    await simulator.goto(`${baseUrl}/admin/demo-simulator`, { waitUntil: 'networkidle' });
    await simulator.getByLabel('Target sensor node').selectOption({ index: 1 });
    await simulator.getByRole('button', { name: 'Flame Detected' }).click();
    await simulator.waitForFunction(() => /Demo alert #\d+ created\./.test(document.querySelector('.apple-simulator-result > p')?.textContent ?? ''));
    const message = await simulator.locator('.apple-simulator-result > p').first().textContent();
    const alertId = message?.match(/#(\d+)/)?.[1];
    if (!alertId) throw new Error(`Simulator did not return an alert ID: ${message}`);

    const beforeLifecycle = await page.request.get(`${baseUrl}/api/alerts/${alertId}/replay`, { headers: headers(token) });
    if (!beforeLifecycle.ok()) throw new Error(`Initial replay API failed (${beforeLifecycle.status()})`);
    const originalTriggeredAt = (await beforeLifecycle.json()).data.alert.triggered_at;
    await page.waitForTimeout(1100);
    await artisan(`App\\Models\\NotificationLog::query()->create(['alert_id'=>${Number(alertId)},'message_status'=>'sent','sent_at'=>now()]);`);
    await page.waitForTimeout(1100);

    const acknowledge = await page.request.post(`${baseUrl}/api/alerts/${alertId}/acknowledgements`, {
        data: { remarks: 'Replay browser verification.' }, headers: headers(token),
    });
    if (!acknowledge.ok()) throw new Error(`Unable to acknowledge alert #${alertId} (${acknowledge.status()})`);
    await page.waitForTimeout(1100);
    const resolve = await page.request.post(`${baseUrl}/api/alerts/${alertId}/resolve`, {
        data: { resolution_type: 'Resolved', remarks: 'Replay lifecycle verified.' }, headers: headers(token),
    });
    if (!resolve.ok()) throw new Error(`Unable to resolve alert #${alertId} (${resolve.status()})`);

    const replayApi = await page.request.get(`${baseUrl}/api/alerts/${alertId}/replay`, { headers: headers(token) });
    if (!replayApi.ok()) throw new Error(`Replay API failed (${replayApi.status()})`);
    const replay = (await replayApi.json()).data;
    if (replay.alert.triggered_at !== originalTriggeredAt) throw new Error('Alert trigger timestamp changed during lifecycle updates');
    const eventTypes = replay.events.map((event) => event.type);
    for (const required of ['trigger', 'notification', 'acknowledgement', 'resolution']) {
        if (!eventTypes.includes(required)) throw new Error(`Replay is missing ${required} evidence`);
    }
    const evidenceOrder = eventTypes.filter((type) => ['trigger', 'notification', 'acknowledgement', 'resolution'].includes(type));
    if (evidenceOrder.join(',') !== 'trigger,notification,acknowledgement,resolution') throw new Error(`Unexpected replay order: ${evidenceOrder.join(',')}`);
    const countsBeforePlayback = await operationalCounts();
    const replayUrl = `${baseUrl}/admin/areas/${replay.alert.area_id}/twin?presentation=1&replay=${alertId}`;
    await page.goto(replayUrl, { waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Incident Replay Theatre', exact: true }).waitFor();
    await page.getByText('REPLAY', { exact: true }).waitFor();
    await page.getByLabel('Replay status').getByText('SIMULATION', { exact: true }).waitFor();
    await page.getByLabel('Replay status').getByText(`ALT-${alertId.padStart(4, '0')}`, { exact: true }).waitFor();

    const pageAlertId = await page.locator('[data-replay-root]').evaluate((root) => JSON.parse(root.dataset.replayPayload).alert.id);
    if (String(pageAlertId) !== alertId || String(replay.alert.id) !== alertId) throw new Error('Replay identity mismatch');

    const controllerState = await page.locator('[data-replay-root]').evaluate((root) => ({
        initialized: root.dataset.replayInitialized,
        error: root.dataset.replayError,
        payload: root.dataset.replayPayload?.slice(0, 80),
    }));
    if (controllerState.initialized !== 'true') throw new Error(`Replay controller was not initialized: ${JSON.stringify(controllerState)}`);

    await context.setOffline(true);
    await page.locator('[data-replay-offline]').waitFor({ state: 'visible' });
    await context.setOffline(false);
    await page.locator('[data-replay-offline]').waitFor({ state: 'hidden' });

    const scrubber = page.locator('[data-replay-scrubber]');
    if (await scrubber.inputValue() !== '0') throw new Error('Replay did not start at the beginning');
    await page.getByRole('button', { name: 'Next replay event' }).click();
    const nextValue = Number(await scrubber.inputValue());
    if (nextValue <= 0) throw new Error('Next event did not advance the replay');
    await page.getByRole('button', { name: 'Previous replay event' }).click();
    if (Number(await scrubber.inputValue()) >= nextValue) throw new Error('Previous event did not move back');
    await page.getByRole('button', { name: 'Next replay event' }).click();
    await page.getByRole('button', { name: 'Play incident replay' }).click();
    const playingValue = Number(await scrubber.inputValue());
    await page.waitForTimeout(350);
    if (Number(await scrubber.inputValue()) <= playingValue) throw new Error('Play did not advance the replay clock');
    await page.getByRole('button', { name: 'Pause incident replay' }).click();
    for (const value of ['0.5', '1', '2']) {
        await page.locator('[data-replay-speed]').selectOption(value);
        if (await page.locator('[data-replay-speed]').inputValue() !== value) throw new Error(`Replay speed did not change to ${value}x`);
    }
    await page.getByRole('button', { name: 'Restart incident replay' }).click();
    if (await scrubber.inputValue() !== '0') throw new Error('Restart did not return to the beginning');

    await page.keyboard.press('ArrowRight');
    if (Number(await scrubber.inputValue()) <= 0) throw new Error('Right Arrow did not move to the next event');
    await page.keyboard.press('ArrowLeft');
    if (await scrubber.inputValue() !== '0') throw new Error('Left Arrow did not move to the previous event');
    await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Pause incident replay' }).waitFor();
    await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Play incident replay' }).waitFor();

    const max = await scrubber.getAttribute('max');
    await scrubber.fill(max);
    await scrubber.dispatchEvent('input');
    await page.getByRole('heading', { name: 'Resolution', exact: true }).waitFor();
    await page.keyboard.press('Home');
    if (await scrubber.inputValue() !== '0') throw new Error('Home key did not restart replay');

    await page.emulateMedia({ reducedMotion: 'reduce' });
    const animated = await page.locator('[data-replay-root] *').evaluateAll((elements) => elements
        .map((element) => getComputedStyle(element).animationName)
        .filter((name) => name && name !== 'none'));
    if (animated.length) throw new Error(`Reduced motion still animates: ${[...new Set(animated)].join(', ')}`);
    await page.emulateMedia({ reducedMotion: 'no-preference' });

    for (const viewport of viewports) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await page.goto(replayUrl, { waitUntil: 'networkidle' });
        const stage = page.locator('[data-replay-stage]');
        const before = await stage.boundingBox();
        await page.waitForTimeout(750);
        const after = await stage.boundingBox();
        if (!before || !after) throw new Error(`Replay stage missing at ${viewport.name}`);
        for (const key of ['x', 'y', 'width', 'height']) {
            if (Math.abs(before[key] - after[key]) > 0.5) throw new Error(`Replay stage moved at ${viewport.name}: ${key}`);
        }
        if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)) throw new Error(`Horizontal overflow at ${viewport.name}`);
        await page.screenshot({ path: path.join(outputDir, `replay-${viewport.name}.png`), fullPage: false });
    }

    const countsAfterPlayback = await operationalCounts();
    if (JSON.stringify(countsBeforePlayback) !== JSON.stringify(countsAfterPlayback)) {
        throw new Error(`Replay mutated operational tables: ${JSON.stringify({ countsBeforePlayback, countsAfterPlayback })}`);
    }

    await simulator.close();
    console.log(`Incident Replay Theatre lifecycle, controls, API identity, reduced motion, and viewport stability passed for alert #${alertId}.`);
} finally {
    await browser.close();
}
