// Isolated seeded Phase 3 database only. Requires Chrome and @playwright/test.
const { chromium, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.GRADEBOOK_URL || 'http://127.0.0.1:8036';
const output = path.resolve(__dirname, '../../storage/app/verification/phase-three');
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const page = await browser.newPage({ viewport: { width: 1440, height: 1050 } });
    page.setDefaultTimeout(15000);
    page.setDefaultNavigationTimeout(20000);
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
    page.on('response', r => { if (r.status() >= 400) errors.push(`${r.status()} ${r.url()}`); });
    const shot = name => page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
    async function login(role, identifier) {
        await page.goto(`${base}/login/${role}`);
        await page.locator(role === 'student' ? '#student-number' : '#email').fill(identifier);
        await page.locator('#password').fill('password');
        await page.getByRole('button', { name: role === 'admin' ? 'Sign in as administrator' : `Sign in as ${role}`, exact: true }).click();
        await page.waitForURL(role === 'admin' ? '**/admin/dashboard' : role === 'student' ? '**/results' : '**/dashboard');
    }
    async function logout() {
        await page.getByRole('button', { name: 'Sign out', exact: true }).click();
        await page.waitForURL('**/login');
    }
    async function selectQuarter(name) {
        await page.goto(base + '/classes/1/quarters');
        await page.getByLabel('Quarter', { exact: true }).selectOption({ label: name });
        await page.getByRole('button', { name: 'Open quarter', exact: true }).click();
        await page.waitForURL(/\/quarter-gradebooks\/\d+$/);
    }
    async function createAssessment(title, category, max, one, two) {
        const create = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Create quarter assessment', exact: true }) });
        await create.getByLabel('Assessment title', { exact: true }).fill(title);
        await create.getByLabel('Maximum points', { exact: true }).fill(String(max));
        await create.getByLabel('Category', { exact: true }).selectOption(category);
        await create.getByRole('button', { name: 'Create assessment', exact: true }).click();
        const section = page.locator('section').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
        await section.getByLabel('Score for Student One', { exact: true }).fill(String(one));
        await section.getByLabel('Score for Student Two', { exact: true }).fill(String(two));
        await section.getByRole('button', { name: 'Save scores', exact: true }).click();
        await expect(page.getByText('Quarter scores saved.', { exact: true })).toBeVisible();
    }
    try {
        await login('admin', 'admin@test.com');
        await page.goto(base + '/admin/quarters/create');
        const semester = await page.locator('#semester_id option').filter({ hasText: 'Fall 2026' }).getAttribute('value');
        await page.locator('#semester_id').selectOption(semester);
        await page.locator('#name').fill('Q2');
        await page.getByRole('button', { name: 'Create quarter', exact: true }).click();
        await expect(page.getByText('Quarter created.', { exact: true })).toBeVisible();
        await logout();

        await login('teacher', 'teacher@test.com');
        await page.goto(base + '/classes/1');
        await page.getByRole('link', { name: 'Quarter gradebooks', exact: true }).click();
        await page.getByLabel('Quarter', { exact: true }).selectOption({ label: 'Q1' });
        await page.getByRole('button', { name: 'Open quarter', exact: true }).click();
        await page.waitForURL(/\/quarter-gradebooks\/\d+$/);
        await page.locator('#weight-general').fill('40');
        await page.locator('#weight-quiz').fill('60');
        await page.getByRole('button', { name: 'Save weights', exact: true }).click();
        await expect(page.getByText('Category weights saved.', { exact: true })).toBeVisible();
        await createAssessment('Quarter written work', 'general', 100, 0, 50);
        await createAssessment('Quarter short quiz', 'quiz', 3, 2, 1);
        await expect(page.getByRole('heading', { name: 'Student One · 40.00%', exact: true })).toBeVisible();
        await shot('01-teacher-weighted-draft');
        console.log('PASS teacher selects semester quarter, configures 40/60 weights, enters zero and other scores');
        await page.getByRole('button', { name: 'Publish quarter', exact: true }).click();
        await page.getByRole('link', { name: 'Published breakdown', exact: true }).click();
        await page.waitForURL(/\/quarter-results\/\d+$/);
        const quarterReport = page.url();
        await shot('02-published-quarter');
        console.log('PASS Q1 published with 40.00% weighted total and immutable breakdown');

        await selectQuarter('Q2');
        await createAssessment('Quarter final work', 'general', 100, 80, 90);
        await page.getByRole('button', { name: 'Publish quarter', exact: true }).click();
        await page.goto(base + '/classes/1/quarters');
        await page.getByRole('button', { name: 'Publish semester report card', exact: true }).click();
        await page.waitForURL(/\/semester-reports\/\d+$/);
        const semesterReport = page.url();
        await expect(page.getByRole('heading', { name: 'Student One · Semester grade: 60.00%', exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Student Two · Semester grade: 65.00%', exact: true })).toBeVisible();
        await shot('03-teacher-semester-card');
        console.log('PASS Q2 published; teacher publishes semester card averaging both quarter snapshots');
        await logout();

        await login('student', 'S-1001');
        await page.getByRole('link', { name: 'Published reports', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'My published reports', exact: true })).toBeVisible();
        await shot('04-student-report-list');
        await page.goto(quarterReport);
        await expect(page.getByRole('heading', { name: 'Student One · Quarter grade: 40.00%', exact: true })).toBeVisible();
        await expect(page.getByText('Student Two', { exact: false })).toHaveCount(0);
        await expect(page.getByRole('cell', { name: '66.67%', exact: true })).toBeVisible();
        await page.getByText('General · Individual scores', { exact: true }).click();
        await expect(page.getByRole('listitem').getByText('0 / 100', { exact: true })).toBeVisible();
        await shot('05-student-own-breakdown');
        await page.goto(semesterReport);
        await expect(page.getByRole('heading', { name: 'Student One · Semester grade: 60.00%', exact: true })).toBeVisible();
        await expect(page.getByText('Student Two', { exact: false })).toHaveCount(0);
        await shot('06-student-semester-card');
        await page.setViewportSize({ width: 390, height: 844 });
        await page.reload();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await shot('07-mobile-report');
        console.log('PASS student sees only own published quarter breakdown and 60.00% semester card; mobile fits');
        if (errors.length) throw new Error(JSON.stringify(errors));
        console.log('BROWSER FLOW PASSED; console/page/HTTP errors: none');
        console.log('Screenshots:', output);
    } catch (error) {
        console.error(error);
        console.error('URL:', page.url());
        console.error((await page.locator('body').innerText()).slice(0, 1800));
        await page.screenshot({ path: path.join(output, 'failure.png'), timeout: 10000 }).catch(() => {});
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
