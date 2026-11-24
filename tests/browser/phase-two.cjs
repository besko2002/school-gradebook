// Run with NODE_PATH pointing to a local @playwright/test installation.
// Use an isolated seeded DB; this creates P2-BIO and learning records.
const { chromium, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.GRADEBOOK_URL || 'http://127.0.0.1:8026';
const output = path.resolve(__dirname, '../../storage/app/verification/phase-two');
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const context = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.setDefaultNavigationTimeout(20000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
    page.on('response', response => { if (response.status() >= 400) errors.push(`${response.status()} ${response.url()}`); });
    const shot = name => page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
    const login = async (role, identifier) => {
        await page.goto(`${base}/login/${role}`);
        await page.locator(role === 'student' ? '#student-number' : '#email').fill(identifier);
        await page.locator('#password').fill('password');
        await page.getByRole('button', { name: role === 'admin' ? 'Sign in as administrator' : `Sign in as ${role}`, exact: true }).click();
        await page.waitForURL(role === 'admin' ? '**/admin/dashboard' : role === 'student' ? '**/results' : '**/dashboard');
    };
    const logout = async () => {
        await page.getByRole('button', { name: 'Sign out', exact: true }).click();
        await page.waitForURL('**/login');
    };
    const selectText = async (selector, text) => {
        const value = await page.locator(selector + ' option').filter({ hasText: text }).first().getAttribute('value');
        await page.locator(selector).selectOption(value);
    };
    try {
        await login('admin', 'admin@test.com');
        await page.goto(base + '/admin/classes');
        await page.locator('#class-name').fill('Phase 2 Biology');
        await page.locator('#class-code').fill('P2-BIO');
        await selectText('#class-semester', 'Fall 2026');
        await selectText('#class-section', 'Grade 10');
        await page.getByRole('button', { name: 'Create class', exact: true }).click();
        await page.waitForURL(/\/admin\/classes\/\d+$/);
        const classId = page.url().split('/').pop();
        const learning = `${base}/learning/classes/${classId}`;
        await selectText('#teacher-id', 'Math Teacher');
        await page.getByRole('button', { name: 'Save assignment' }).click();
        await expect(page.getByText('Teacher assignment updated.')).toBeVisible();
        await selectText('#student-id', 'Student One');
        await page.getByRole('button', { name: 'Enroll student', exact: true }).click();
        await expect(page.getByText('Student enrolled in this class.')).toBeVisible();
        await shot('01-admin-assignment');
        console.log('PASS admin assigns teacher and enrolls student using semester ID');
        await logout();

        await login('teacher', 'teacher@test.com');
        await page.goto(learning);
        await page.getByRole('link', { name: 'Create lesson', exact: true }).click();
        await page.getByLabel('Lesson title').fill('Discover the cell');
        await page.getByLabel('Lesson content').fill('Cells are the building blocks of life. The nucleus stores DNA. Plants include ferns.');
        await page.locator('#attachment').setInputFiles({ name: 'cell-notes.txt', mimeType: 'text/plain', buffer: Buffer.from('Cell notes: nucleus and membrane.') });
        await page.getByRole('button', { name: 'Save lesson', exact: true }).click();
        await page.getByRole('button', { name: 'Publish lesson', exact: true }).click();
        await expect(page.getByText('Lesson published.', { exact: true })).toBeVisible();
        await page.getByRole('link', { name: 'Create quiz', exact: true }).click();
        await page.getByLabel('Quiz title').fill('Cell knowledge check');
        await page.getByLabel('Duration (minutes)').fill('5');
        await page.locator('[name="questions[0][prompt]"]').fill('Where is DNA stored?');
        for (const [i, text] of ['Nucleus', 'Membrane', 'Wall', 'Vacuole'].entries()) {
            await page.locator(`[name="questions[0][choices][${i}]"]`).fill(text);
        }
        await page.locator('[name="questions[0][correct]"]').selectOption('0');
        await page.getByRole('button', { name: 'Add question', exact: true }).click();
        await page.locator('[name="questions[1][prompt]"]').fill('Which is a plant?');
        for (const [i, text] of ['Cat', 'Fern', 'Dog', 'Bird'].entries()) {
            await page.locator(`[name="questions[1][choices][${i}]"]`).fill(text);
        }
        await page.locator('[name="questions[1][correct]"]').selectOption('1');
        await page.getByRole('button', { name: 'Save quiz', exact: true }).click();
        await page.getByRole('button', { name: 'Publish quiz', exact: true }).click();
        await expect(page.getByText('Quiz published. Questions and duration are now locked.')).toBeVisible();
        const reviewUrl = await page.getByRole('link', { name: 'Review attempts' }).getAttribute('href');
        await shot('02-teacher-published');
        console.log('PASS teacher publishes lesson with private material and two-question quiz');
        await logout();

        await login('student', 'S-1001');
        await page.goto(learning);
        await page.getByRole('link', { name: 'Discover the cell', exact: true }).click();
        const downloadEvent = page.waitForEvent('download');
        await page.getByRole('link', { name: 'Download cell-notes.txt', exact: true }).click();
        const download = await downloadEvent;
        expect(download.suggestedFilename()).toBe('cell-notes.txt');
        await page.getByRole('button', { name: 'Mark complete', exact: true }).click();
        await expect(page.getByText('Complete', { exact: true })).toBeVisible();
        await page.getByRole('button', { name: 'Start / resume quiz', exact: true }).click();
        await page.waitForURL(/\/attempts\/\d+$/);
        const attemptUrl = page.url();
        await expect(page.getByText('Where is DNA stored?', { exact: true })).toBeVisible();
        expect(await page.content()).not.toContain('[correct]');
        await page.getByLabel('Nucleus', { exact: true }).check();
        await page.getByRole('button', { name: 'Save answers', exact: true }).click();
        await expect(page.getByLabel('Nucleus', { exact: true })).toBeChecked();
        await page.getByLabel('Fern', { exact: true }).check();
        await shot('03-student-timed-attempt');
        await page.getByRole('button', { name: 'Submit quiz', exact: true }).click();
        await expect(page.getByText('Quiz submitted.', { exact: true })).toBeVisible();
        await expect(page.getByText('Your result is waiting for teacher release.')).toBeVisible();
        await expect(page.getByText('Your score:', { exact: false })).toHaveCount(0);
        await shot('04-score-hidden');
        console.log('PASS student completes lesson, downloads material, saves and submits quiz; score hidden');
        await logout();

        await login('teacher', 'teacher@test.com');
        await page.goto(reviewUrl);
        await expect(page.getByRole('cell', { name: '2 / 2', exact: true })).toBeVisible();
        await page.getByRole('button', { name: 'Release result', exact: true }).click();
        await expect(page.getByText('Result released to student.')).toBeVisible();
        await shot('05-teacher-release');
        console.log('PASS teacher reviews attempt and releases result');
        await logout();

        await login('student', 'S-1001');
        await page.goto(attemptUrl);
        await expect(page.getByRole('heading', { name: 'Your score: 2 / 2', exact: true })).toBeVisible();
        expect(await page.content()).not.toContain('Correct answer:');
        await shot('06-student-score');
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(learning);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await shot('07-student-mobile');
        console.log('PASS student sees released score; mobile learning page has no horizontal overflow');
        if (errors.length) throw new Error('Browser errors: ' + JSON.stringify(errors));
        console.log('BROWSER FLOW PASSED; console/page/HTTP errors: none');
        console.log('Screenshots: ' + output);
    } catch (error) {
        console.error(error);
        console.error('URL:', page.url());
        console.error((await page.locator('body').innerText()).slice(0, 1500));
        await page.screenshot({ path: path.join(output, 'failure.png'), timeout: 10000 }).catch(() => {});
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
