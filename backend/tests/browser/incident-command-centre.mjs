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

    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.setViewportSize({ width: 1440, height: 900 });
    const apiLogin = await page.request.post(`${baseUrl}/api/login`, {
        data: { email, password },
        headers: { Accept: 'application/json' },
    });
    if (!apiLogin.ok()) throw new Error(`API login failed (${apiLogin.status()})`);
    const apiToken = (await apiLogin.json()).token;
    const simulatorPage = await context.newPage();
    await simulatorPage.goto(`${baseUrl}/admin/demo-simulator`, { waitUntil: 'networkidle' });
    await simulatorPage.getByLabel('Target sensor node').selectOption({ index: 1 });
    await simulatorPage.getByRole('button', { name: 'Flame Detected' }).click();
    await simulatorPage.getByRole('link', { name: 'Open Presentation Mode' }).waitFor();
    const simulatorMessage = await simulatorPage.locator('.apple-simulator-result > p').first().textContent();
    const alertId = simulatorMessage?.match(/#(\d+)/)?.[1];
    if (!alertId) throw new Error(`Simulator did not report an alert ID: ${simulatorMessage}`);

    await page.goto(presentationUrl, { waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Critical', exact: true }).waitFor({ timeout: 10_000 });
    await page.getByText('SIMULATION', { exact: true }).waitFor();
    await page.getByText(`Incident #${alertId}`, { exact: true }).waitFor();
    await page.screenshot({ path: path.join(outputDir, 'story-critical.png') });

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
    await page.screenshot({ path: path.join(outputDir, 'story-response.png') });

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
    await page.screenshot({ path: path.join(outputDir, 'story-resolved.png') });

    simulatorPage.once('dialog', (dialog) => dialog.accept());
    await simulatorPage.getByRole('button', { name: 'Clear Demo Data' }).click();
    await simulatorPage.getByText('Simulation data cleared. Real device data was not changed.').waitFor();
    await page.reload({ waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Normal', exact: true }).waitFor({ timeout: 10_000 });
    await page.getByText('Monitoring normal', { exact: true }).waitFor();
    await page.screenshot({ path: path.join(outputDir, 'story-normal.png') });

    await workspacePage.close();
    await simulatorPage.close();
    console.log(`Incident Command Centre visual checks and alert #${alertId} lifecycle story passed.`);
} finally {
    await browser.close();
}
