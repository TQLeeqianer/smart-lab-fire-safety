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
const recordVideo = process.env.SAFELAB_RECORD_VIDEO === '1';
const viewports = [
    { name: '1920x1080', width: 1920, height: 1080 },
    { name: '1440x900', width: 1440, height: 900 },
    { name: '1024x768', width: 1024, height: 768 },
    { name: '390x844', width: 390, height: 844 },
];

async function captureStateMatrix(page, presentationUrl, state, heading) {
    for (const viewport of viewports) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await page.goto(presentationUrl, { waitUntil: 'networkidle' });
        await page.getByRole('heading', { name: heading, exact: true }).waitFor({ timeout: 10_000 });
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
        if (overflow) throw new Error(`${state} has horizontal overflow at ${viewport.name}`);
        const stage = page.locator('[data-command-stage]');
        const before = await stage.boundingBox();
        await page.waitForTimeout(750);
        const after = await stage.boundingBox();
        if (!before || !after) throw new Error(`${state} stage missing at ${viewport.name}`);
        for (const key of ['x', 'y', 'width', 'height']) {
            if (Math.abs(before[key] - after[key]) > 0.5) {
                throw new Error(`${state} stage moved at ${viewport.name}: ${key}`);
            }
        }
        await page.screenshot({
            path: path.join(outputDir, `${state}-${viewport.name}.png`),
            fullPage: viewport.width < 761,
        });
    }
}

await mkdir(outputDir, { recursive: true });
const browser = await chromium.launch({ headless: true });
const context = await browser.newContext(recordVideo ? {
    viewport: { width: 1440, height: 900 },
    recordVideo: { dir: outputDir, size: { width: 1440, height: 900 } },
} : {});
const page = await context.newPage();
const presentationVideo = page.video();

try {
    await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'networkidle' });
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await Promise.all([
        page.waitForURL(/\/admin\//),
        page.getByRole('button', { name: 'Log In' }).click(),
    ]);

    const presentationUrl = `${baseUrl}/admin/areas/${areaId}/twin?presentation=1`;
    const apiLogin = await page.request.post(`${baseUrl}/api/login`, {
        data: { email, password },
        headers: { Accept: 'application/json' },
    });
    if (!apiLogin.ok()) throw new Error(`API login failed (${apiLogin.status()})`);
    const apiToken = (await apiLogin.json()).token;
    const simulatorPage = await context.newPage();
    await simulatorPage.goto(`${baseUrl}/admin/demo-simulator`, { waitUntil: 'networkidle' });
    await simulatorPage.getByLabel('Target sensor node').selectOption({ index: 1 });

    if (recordVideo) {
        await page.goto(presentationUrl, { waitUntil: 'networkidle' });
        await page.getByRole('heading', { name: 'Normal', exact: true }).waitFor();
        await page.waitForTimeout(1800);
    } else {
        await captureStateMatrix(page, presentationUrl, 'normal', 'Normal');

        const nodesResponse = await page.request.get(`${baseUrl}/api/sensor-nodes`, {
            headers: { Accept: 'application/json', Authorization: `Bearer ${apiToken}` },
        });
        if (!nodesResponse.ok()) throw new Error(`Unable to load sensor nodes (${nodesResponse.status()})`);
        const node = (await nodesResponse.json()).data.find((item) => item.node_code === 'NODE-001');
        if (!node) throw new Error('NODE-001 was not available for the warning-state check');
        const updateThreshold = async (temperature) => {
            const response = await page.request.put(`${baseUrl}/api/sensor-nodes/${node.id}/thresholds`, {
                data: {
                    area_id: node.area_id,
                    node_code: node.node_code,
                    smoke_threshold: node.smoke_threshold,
                    temperature_threshold: temperature,
                    flame_threshold: node.flame_threshold,
                    node_status: node.node_status,
                },
                headers: { Accept: 'application/json', Authorization: `Bearer ${apiToken}` },
            });
            if (!response.ok()) throw new Error(`Unable to set warning threshold (${response.status()})`);
        };
        await updateThreshold(33.75);
        await simulatorPage.getByRole('button', { name: 'Normal Reading' }).click();
        await simulatorPage.getByText('Normal demo reading recorded. No alert created.').waitFor();
        await captureStateMatrix(page, presentationUrl, 'warning', 'Warning');
        await updateThreshold(45);
    }

    await simulatorPage.getByRole('button', { name: 'Flame Detected' }).click();
    await simulatorPage.waitForFunction(() => /Demo alert #\d+ created\./.test(
        document.querySelector('.apple-simulator-result > p')?.textContent ?? '',
    ));
    const simulatorMessage = await simulatorPage.locator('.apple-simulator-result > p').first().textContent();
    const alertId = simulatorMessage?.match(/#(\d+)/)?.[1];
    if (!alertId) throw new Error(`Simulator did not report an alert ID: ${simulatorMessage}`);

    await page.goto(presentationUrl, { waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Critical', exact: true }).waitFor({ timeout: 10_000 });
    await page.getByText('SIMULATION', { exact: true }).waitFor();
    await page.getByText(`Incident #${alertId}`, { exact: true }).waitFor();
    if (recordVideo) {
        await page.waitForTimeout(1800);
    } else {
        await captureStateMatrix(page, presentationUrl, 'critical', 'Critical');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(presentationUrl, { waitUntil: 'networkidle' });
        const animated = await page.locator('[data-command-stage] *').evaluateAll((elements) => elements
            .map((element) => getComputedStyle(element).animationName)
            .filter((name) => name && name !== 'none'));
        if (animated.length) throw new Error(`Reduced motion still animates: ${[...new Set(animated)].join(', ')}`);
        await page.screenshot({ path: path.join(outputDir, 'critical-reduced-motion.png') });
        await page.emulateMedia({ reducedMotion: 'no-preference' });
    }

    const apiResponse = await page.request.get(`${baseUrl}/api/alerts/${alertId}`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${apiToken}` },
    });
    if (!apiResponse.ok()) throw new Error(`Alert #${alertId} was not visible through the API (${apiResponse.status()})`);
    const apiAlert = await apiResponse.json();
    if (String(apiAlert.data?.id ?? apiAlert.id) !== alertId) throw new Error('API returned a different alert ID');

    const componentId = await page.locator('[wire\\:id]').first().getAttribute('wire:id');
    if (!componentId) throw new Error('Presentation Livewire component ID was not found');
    await page.evaluate(({ id, incidentId }) => window.Livewire.find(id).call('acknowledgeIncident', Number(incidentId)), {
        id: componentId,
        incidentId: alertId,
    });
    await page.reload({ waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Response in Progress', exact: true }).waitFor({ timeout: 10_000 });
    await page.getByText(`Incident #${alertId}`, { exact: true }).waitFor();
    if (recordVideo) await page.waitForTimeout(1800);
    else await captureStateMatrix(page, presentationUrl, 'response', 'Response in Progress');

    const workspacePage = await context.newPage();
    await workspacePage.goto(`${baseUrl}/admin/alerts`, { waitUntil: 'networkidle' });
    await workspacePage.locator('.apple-alert-card').filter({ hasText: 'Flame Detected' }).first().click();
    await workspacePage.getByText(`ID: AL-${alertId.padStart(4, '0')}`, { exact: true }).waitFor();
    await workspacePage.getByLabel('Incident remarks').fill('Competition demo response verified.');
    await workspacePage.getByRole('button', { name: 'Save Remarks' }).click();
    workspacePage.once('dialog', (dialog) => dialog.accept());
    await workspacePage.getByRole('button', { name: 'Resolve', exact: true }).click();
    await workspacePage.getByText('Alert marked as Resolved.').waitFor();

    await page.bringToFront();
    await page.reload({ waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Resolved', exact: true }).waitFor({ timeout: 10_000 });
    await page.getByText(`Incident #${alertId}`, { exact: true }).waitFor();
    if (recordVideo) await page.waitForTimeout(1800);
    else await captureStateMatrix(page, presentationUrl, 'resolved', 'Resolved');

    simulatorPage.once('dialog', (dialog) => dialog.accept());
    await simulatorPage.getByRole('button', { name: 'Clear Demo Data' }).click();
    await simulatorPage.getByText('Simulation data cleared. Real device data was not changed.').waitFor();
    await page.reload({ waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Normal', exact: true }).waitFor({ timeout: 10_000 });
    await page.getByText('Monitoring normal', { exact: true }).waitFor();
    if (recordVideo) await page.waitForTimeout(1800);
    else await page.screenshot({ path: path.join(outputDir, 'story-normal.png') });

    await workspacePage.close();
    await simulatorPage.close();
    if (recordVideo && presentationVideo) {
        await page.close();
        await presentationVideo.saveAs(path.join(outputDir, 'incident-command-centre-demo.webm'));
    }
    console.log(`Incident Command Centre ${recordVideo ? 'video' : 'five-state visual matrix'} and alert #${alertId} lifecycle story passed.`);
} finally {
    await browser.close();
}
