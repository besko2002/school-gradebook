// Run against an isolated copy of the verified Phase 3 DB (published Math 101 card).
// Admin and guardian use independent Chrome contexts/cookie jars.
const { chromium, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.GRADEBOOK_URL || 'http://127.0.0.1:8046';
const output = path.resolve(__dirname, '../../storage/app/verification/phase-four');
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const adminContext = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
    const guardianContext = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
    const admin = await adminContext.newPage();
    const guardian = await guardianContext.newPage();
    const errors = [];
    let expectRevocation = false;
    for (const page of [admin, guardian]) {
        page.setDefaultTimeout(15000);
        page.setDefaultNavigationTimeout(20000);
        page.on('pageerror', e => errors.push(e.message));
        page.on('console', m => {
            if (m.type() === 'error' && !(page === guardian && expectRevocation && m.text().includes('403'))) errors.push(m.text());
        });
        page.on('response', r => {
            if (r.status() >= 400 && !(page === guardian && expectRevocation && r.status() === 403)) errors.push(`${r.status()} ${r.url()}`);
        });
    }
    const shot = (page, name) => page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
    try {
        await admin.goto(base + '/login/admin');
        await admin.locator('#email').fill('admin@test.com');
        await admin.locator('#password').fill('password');
        await admin.getByRole('button', { name: 'Sign in as administrator', exact: true }).click();
        await admin.waitForURL('**/admin/dashboard');
        await admin.getByRole('link', { name: 'Guardians', exact: true }).click();
        await admin.getByLabel('Guardian name', { exact: true }).fill('Browser Guardian');
        await admin.getByLabel('Contact email', { exact: true }).fill(`browser.guardian.${Date.now()}@example.test`);
        await admin.getByLabel('Student One · S-1001', { exact: true }).check();
        await admin.getByLabel('Student Three · S-1003', { exact: true }).check();
        await admin.getByRole('button', { name: 'Create guardian', exact: true }).click();
        await admin.waitForURL(/\/admin\/guardians\/\d+$/);
        const adminGuardianUrl = admin.url();
        await admin.getByLabel('Access duration (days)', { exact: true }).fill('7');
        await admin.getByRole('button', { name: 'Issue / renew access link', exact: true }).click();
        const accessUrl = await admin.locator('#guardian-access-url').inputValue();
        expect(accessUrl).toContain('/guardian/access/');
        await expect(admin.getByText('No email has been sent.', { exact: false })).toBeVisible();
        await shot(admin, '01-admin-copy-link');
        console.log('PASS admin links guardian to Student One/Three and copies one-time expiring link');

        await guardian.goto(accessUrl);
        await expect(guardian.getByRole('heading', { name: 'Open guardian access', exact: true })).toBeVisible();
        await guardian.getByRole('button', { name: 'Open guardian portal', exact: true }).click();
        await guardian.waitForURL(/\/guardian\/?$/);
        await expect(guardian.getByRole('heading', { name: 'Student One · Published semester cards', exact: true })).toBeVisible();
        await expect(guardian.locator('body')).not.toContainText('Student Two');
        const sessionCookie = (await guardianContext.cookies()).find(c => c.name === 'school_gradebook_guardian');
        expect(sessionCookie).toBeTruthy();
        expect(sessionCookie.httpOnly).toBe(true);
        expect(sessionCookie.path).toBe('/guardian');
        await shot(guardian, '02-guardian-student-selector');
        await guardian.getByRole('link', { name: 'View published report card', exact: true }).click();
        await guardian.waitForURL(/\/guardian\/students\/\d+\/reports\/\d+$/);
        const reportUrl = guardian.url();
        await expect(guardian.getByRole('heading', { name: 'Student One · Semester grade: 60.00%', exact: true })).toBeVisible();
        await expect(guardian.locator('body')).not.toContainText('Student Two');
        await shot(guardian, '03-guardian-own-published-card');
        console.log('PASS guardian session sees correct published 60.00% card, with no classmate data');

        const third = await guardian.locator('#linked-student option').filter({ hasText: 'Student Three' }).getAttribute('value');
        await guardian.locator('#linked-student').selectOption(third);
        await guardian.getByRole('button', { name: 'View student reports', exact: true }).click();
        await expect(guardian.getByText('No published semester report cards for this student.', { exact: true })).toBeVisible();
        await guardian.goto(reportUrl);
        await guardian.setViewportSize({ width: 390, height: 844 });
        await guardian.reload();
        await expect(guardian.getByRole('heading', { name: 'Student One · Semester grade: 60.00%', exact: true })).toBeVisible();
        expect(await guardian.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await shot(guardian, '04-guardian-mobile');
        console.log('PASS linked-student selector excludes unpublished cards; mobile report has no horizontal overflow');

        await admin.goto(adminGuardianUrl);
        await admin.getByRole('button', { name: 'Revoke guardian access', exact: true }).click();
        await expect(admin.getByText('Guardian access revoked. All existing guardian sessions are blocked.', { exact: true })).toBeVisible();
        await shot(admin, '05-admin-revoked');
        expectRevocation = true;
        const revokedResponse = await guardian.goto(reportUrl);
        expect(revokedResponse.status()).toBe(403);
        await expect(guardian.getByRole('heading', { name: 'Guardian access unavailable', exact: true })).toBeVisible();
        await expect(guardian.locator('body')).not.toContainText('60.00%');
        await shot(guardian, '06-existing-session-blocked');
        const portalResponse = await guardian.goto(base + '/guardian');
        expect(portalResponse.status()).toBe(403);
        await expect(admin.getByRole('heading', { name: 'Browser Guardian', exact: true })).toBeVisible();
        console.log('PASS admin revokes access; already-signed-in guardian gets 403 on direct report and portal URLs');
        if (errors.length) throw new Error('Unexpected browser errors: ' + JSON.stringify(errors));
        console.log('BROWSER FLOW PASSED; no unexpected console/page/HTTP errors (revocation 403s expected)');
        console.log('Screenshots:', output);
    } catch (error) {
        console.error(error);
        for (const [name, page] of [['admin', admin], ['guardian', guardian]]) {
            console.error(name + ' URL:', page.url());
            console.error((await page.locator('body').innerText().catch(() => '')).slice(0, 1500));
            await page.screenshot({ path: path.join(output, 'failure-' + name + '.png'), timeout: 10000 }).catch(() => {});
        }
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
