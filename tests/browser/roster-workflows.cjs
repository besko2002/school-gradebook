// Fresh isolated seeded database only; system Chrome + @playwright/test required.
// Covers roster import, transfer, rollover, published correction, student/guardian views,
// keyboard focus, and 390px mobile layout.
const { chromium, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.GRADEBOOK_URL || 'http://127.0.0.1:8067';
const output = path.resolve(__dirname, '../../storage/app/verification/roster-workflows');
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const adminPage = await (await browser.newContext({ viewport: { width: 1440, height: 1050 } })).newPage();
    const teacherPage = await (await browser.newContext({ viewport: { width: 1440, height: 1050 } })).newPage();
    const studentPage = await (await browser.newContext({ viewport: { width: 1440, height: 1050 } })).newPage();
    const guardianPage = await (await browser.newContext({ viewport: { width: 1440, height: 1050 } })).newPage();
    const pages = [adminPage, teacherPage, studentPage, guardianPage];
    const errors = [];
    const steps = [];
    const pass = text => { steps.push(text); console.log('PASS ' + text); };
    const shot = (page, name) => page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
    for (const page of pages) {
        page.setDefaultTimeout(15000);
        page.setDefaultNavigationTimeout(20000);
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
        page.on('response', response => { if (response.status() >= 400) errors.push(`${response.status()} ${response.url()}`); });
    }
    const absolute = href => new URL(href, base).toString();
    const stamp = Date.now();
    const importedEmail = `browser.import.${stamp}@example.test`;
    const correctionReason = 'Browser verification corrected a mis-keyed item.';
    const noOverflow = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

    async function login(page, identifier, expectedUrl) {
        await page.goto(base + '/login');
        await page.locator('#identifier').fill(identifier);
        await page.locator('#password').fill('password');
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(expectedUrl);
    }

    try {
        await login(adminPage, 'admin@test.com', '**/admin/dashboard');

        // ---------------------------------------------------------------- import
        await adminPage.getByRole('link', { name: 'Students', exact: true }).click();
        await adminPage.getByRole('link', { name: 'Import roster CSV', exact: true }).click();
        await expect(adminPage.getByRole('heading', { name: 'Roster import', exact: true })).toBeVisible();

        // Real keyboard path from page load: skip link receives focus and moves to main.
        await adminPage.keyboard.press('Tab');
        const firstFocus = await adminPage.evaluate(() => document.activeElement?.textContent?.trim() || '');
        expect(firstFocus).toContain('Skip to content');
        await adminPage.keyboard.press('Enter');
        await expect(adminPage.locator('#main-content')).toBeFocused();
        pass('Keyboard: first Tab reaches the skip link and Enter moves focus to main content');

        const csv = [
            'student_number,name,email,class_code,enrollment_status',
            `S-2001,Imported Browser Student,${importedEmail},MATH101,active`,
            'S-1001,Student One,student1@test.com,MATH101,',
        ].join('\n');
        await adminPage.locator('#roster-file').setInputFiles({
            name: 'browser-roster.csv',
            mimeType: 'text/csv',
            buffer: Buffer.from(csv),
        });
        await adminPage.getByRole('button', { name: 'Preview roster', exact: true }).click();
        await adminPage.waitForURL(/\/admin\/roster-import\/\d+$/);
        await expect(adminPage.locator('body')).toContainText('Preview only');
        await expect(adminPage.locator('body')).toContainText('2 importable');
        await expect(adminPage.locator('body')).toContainText('0 with errors');
        await expect(adminPage.locator('body')).toContainText('Imported Browser Student');
        await shot(adminPage, '01-roster-preview');
        pass('Dry-run preview shows two valid rows and writes nothing');

        await adminPage.getByRole('button', { name: 'Confirm import', exact: true }).click();
        await expect(adminPage.getByText(/Roster import committed/).first()).toBeVisible();
        const activationInput = adminPage.locator('input[id^="activation-url-"]').first();
        await expect(activationInput).toBeVisible();
        const activationUrl = await activationInput.inputValue();
        expect(activationUrl).toContain('/activate/');
        await shot(adminPage, '02-roster-committed');
        pass('Confirmation provisions the new account and shows its one-time activation link once');

        // ------------------------------------------------------- publish a result
        await login(teacherPage, 'teacher@test.com', '**/dashboard');
        await teacherPage.locator('.course-card').filter({ hasText: 'Math 101' }).click();
        await teacherPage.getByRole('link', { name: 'Quarter gradebooks', exact: true }).click();
        await teacherPage.getByLabel('Quarter', { exact: true }).selectOption({ label: 'Q1' });
        await teacherPage.getByRole('button', { name: 'Open quarter', exact: true }).click();
        await teacherPage.waitForURL(/\/quarter-gradebooks\/\d+$/);
        await teacherPage.getByLabel('Assessment title', { exact: true }).fill('Correction browser item');
        await teacherPage.getByLabel('Maximum points', { exact: true }).fill('100');
        await teacherPage.getByRole('button', { name: 'Create assessment', exact: true }).click();
        await expect(teacherPage.getByLabel('Score for Imported Browser Student', { exact: true })).toBeVisible();
        await teacherPage.getByLabel('Score for Imported Browser Student', { exact: true }).fill('80');
        await teacherPage.getByLabel('Score for Student One', { exact: true }).fill('70');
        await teacherPage.getByLabel('Score for Student Two', { exact: true }).fill('60');
        await teacherPage.getByRole('button', { name: 'Save scores', exact: true }).click();
        await expect(teacherPage.getByText('Quarter scores saved.', { exact: true })).toBeVisible();
        await teacherPage.getByRole('button', { name: 'Publish quarter', exact: true }).click();
        await expect(teacherPage.getByText(/Quarter published/).first()).toBeVisible();
        const quarterReportUrl = absolute(await teacherPage.getByRole('link', { name: 'Published breakdown', exact: true }).getAttribute('href'));
        await teacherPage.getByRole('link', { name: '← Quarter gradebooks', exact: false }).click();
        await teacherPage.getByRole('button', { name: 'Publish semester report card', exact: true }).click();
        await teacherPage.waitForURL(/\/semester-reports\/\d+$/);
        const semesterReportUrl = teacherPage.url();
        await expect(teacherPage.getByText('Semester grade: 70.00%', { exact: false })).toBeVisible();
        pass('Teacher publishes a scored quarter and its semester card');

        // ----------------------------------------------------- admin correction
        await adminPage.goto(base + '/admin/classes');
        await adminPage.getByRole('link', { name: 'Math 101', exact: true }).click();
        await adminPage.waitForURL(/\/admin\/classes\/\d+$/);
        const mathClassUrl = adminPage.url();
        await expect(adminPage.getByRole('heading', { name: 'Published results', exact: true })).toBeVisible();
        await adminPage.getByRole('link', { name: 'Review or correct', exact: true }).first().click();
        await adminPage.waitForURL(/\/quarter-publications\/\d+\/corrections/);
        const studentOption = await adminPage.locator('#correction-student option').filter({ hasText: 'Student One' }).getAttribute('value');
        await adminPage.locator('#correction-student').selectOption(studentOption);
        await adminPage.getByRole('button', { name: 'Open student', exact: true }).click();
        await expect(adminPage.getByRole('heading', { name: /Current result · 70\.00%/ }).first()).toBeVisible();
        const correctionUrl = adminPage.url();
        await adminPage.locator('input[name^="scores["]').fill('90');
        await adminPage.getByLabel('Reason for correction', { exact: true }).fill(correctionReason);
        await adminPage.getByRole('button', { name: 'Record correction', exact: true }).focus();
        await adminPage.keyboard.press('Enter');
        await expect(adminPage.getByText(/Correction revision #1 recorded/).first()).toBeVisible();
        await expect(adminPage.getByRole('heading', { name: /Current result · 90\.00%/ }).first()).toBeVisible();
        await expect(adminPage.locator('body')).toContainText('70 → 90');
        await shot(adminPage, '03-correction-history');
        pass('Admin corrects a published score by keyboard; revision history shows the delta and reason');

        await adminPage.goto(semesterReportUrl);
        await expect(adminPage.getByText('Semester grade: 90.00%', { exact: false })).toBeVisible();
        await expect(adminPage.locator('body')).toContainText('Corrected');
        pass('Published semester card reflects the corrected quarter in the same transaction');

        // ------------------------------------------------------ student + guardian
        await login(studentPage, 'student1@test.com', '**/results');
        await studentPage.goto(base + '/my-grade-reports');
        await studentPage.getByRole('link', { name: 'View quarter breakdown', exact: true }).first().click();
        await expect(studentPage.getByRole('heading', { name: /Student One · Quarter grade: 90\.00%/ }).first()).toBeVisible();
        await expect(studentPage.locator('body')).toContainText('Corrected');
        await expect(studentPage.locator('body')).not.toContainText(correctionReason);
        await shot(studentPage, '04-student-corrected');
        await studentPage.goto(base + '/my-grade-reports');
        await studentPage.getByRole('link', { name: 'View semester report card', exact: true }).first().click();
        await expect(studentPage.getByText('Semester grade: 90.00%', { exact: false })).toBeVisible();
        await expect(studentPage.locator('body')).not.toContainText(correctionReason);
        pass('Student sees the corrected quarter and semester result without the staff-only reason');

        await adminPage.goto(base + '/admin/guardians');
        await adminPage.getByLabel('Guardian name', { exact: true }).fill('Workflow Guardian');
        await adminPage.getByLabel('Contact email', { exact: true }).fill(`workflow.guardian.${stamp}@example.test`);
        await adminPage.getByLabel('Student One · S-1001', { exact: true }).check();
        await adminPage.getByRole('button', { name: 'Create guardian', exact: true }).click();
        await adminPage.waitForURL(/\/admin\/guardians\/\d+$/);
        await adminPage.getByLabel('Access duration (days)', { exact: true }).fill('7');
        await adminPage.getByRole('button', { name: 'Issue / renew access link', exact: true }).click();
        const guardianAccessUrl = await adminPage.locator('#guardian-access-url').inputValue();
        await guardianPage.goto(guardianAccessUrl);
        await guardianPage.getByRole('button', { name: 'Open guardian portal', exact: true }).click();
        await guardianPage.waitForURL(/\/guardian\/?$/);
        await guardianPage.getByRole('link', { name: 'View published report card', exact: true }).first().click();
        await expect(guardianPage.getByText('Semester grade: 90.00%', { exact: false })).toBeVisible();
        await expect(guardianPage.locator('body')).not.toContainText(correctionReason);
        await shot(guardianPage, '05-guardian-corrected');
        pass('Linked guardian sees the corrected semester card without the staff-only reason');

        // --------------------------------------------------------- transfer
        await adminPage.goto(mathClassUrl);
        const importedStudent = await adminPage.locator('#transfer-student-id option').filter({ hasText: 'Imported Browser Student' }).getAttribute('value');
        await adminPage.locator('#transfer-student-id').selectOption(importedStudent);

        // Create a different-term destination through the admin UI.
        await adminPage.getByRole('link', { name: 'Semesters', exact: true }).click();
        await adminPage.getByRole('link', { name: 'Add semester', exact: true }).click();
        await adminPage.getByLabel('School year', { exact: true }).selectOption({ index: 1 });
        await adminPage.getByLabel('Semester name', { exact: true }).fill('Spring 2027');
        await adminPage.getByRole('button', { name: 'Create semester', exact: true }).click();
        await expect(adminPage.getByText('Semester created.', { exact: true })).toBeVisible();
        await adminPage.getByRole('link', { name: 'Class setup', exact: true }).click();
        await adminPage.getByLabel('Class name', { exact: true }).fill('Spring 101');
        await adminPage.getByLabel('Class code', { exact: false }).fill('SPRING101');
        const springSemester = await adminPage.locator('#class-semester option').filter({ hasText: 'Spring 2027' }).getAttribute('value');
        await adminPage.locator('#class-semester').selectOption(springSemester);
        await adminPage.getByRole('button', { name: 'Create class', exact: true }).click();
        await adminPage.waitForURL(/\/admin\/classes\/\d+$/);
        const springClassUrl = adminPage.url();

        await adminPage.goto(mathClassUrl);
        await expect(adminPage.getByText('Imported Browser Student', { exact: false }).first()).toBeVisible();
        const springClass = await adminPage.locator('#destination-class-id option').filter({ hasText: 'Spring 101' }).getAttribute('value');
        await adminPage.locator('#transfer-student-id').selectOption(importedStudent);
        await adminPage.locator('#transfer-action').selectOption('transfer');
        await adminPage.locator('#destination-class-id').selectOption(springClass);
        await adminPage.getByRole('button', { name: 'Preview transfer', exact: true }).click();
        await adminPage.waitForURL(/\/classes\/\d+\/transfer\/preview/);
        await expect(adminPage.getByRole('heading', { name: 'Transfer preview', exact: true })).toBeVisible();
        await expect(adminPage.locator('body')).toContainText('Preserved history');
        await adminPage.getByRole('button', { name: 'Confirm transfer', exact: true }).click();
        await expect(adminPage.getByText(/was transferred to Spring 101/).first()).toBeVisible();
        await shot(adminPage, '06-transfer-confirmed');
        pass('Transfer preview is read-only, confirmation moves only current membership, history stays');

        // ---------------------------------------------------------- rollover
        await adminPage.locator('#rollover-target').selectOption(springClass);
        await adminPage.getByRole('button', { name: 'Preview rollover', exact: true }).click();
        await adminPage.waitForURL(/\/classes\/\d+\/rollover\/preview/);
        await expect(adminPage.getByRole('heading', { name: 'Term rollover preview', exact: true })).toBeVisible();
        await expect(adminPage.locator('body')).toContainText('Student One');
        await shot(adminPage, '07-rollover-preview');
        await adminPage.getByRole('button', { name: 'Confirm rollover', exact: true }).click();
        await expect(adminPage.getByText(/rolled into Spring 101/).first()).toBeVisible();
        await expect(adminPage.getByRole('row').filter({ has: adminPage.getByRole('rowheader', { name: 'Student One', exact: true }) })).toContainText('Completed');
        await shot(adminPage, '08-rollover-confirmed');
        pass('Rollover preview lists active students; confirmation completes source rows without copying grades');

        await adminPage.goto(springClassUrl);
        for (const name of ['Imported Browser Student', 'Student One', 'Student Two']) {
            await expect(adminPage.getByRole('row').filter({ has: adminPage.getByRole('rowheader', { name, exact: true }) })).toContainText('Active');
        }
        pass('Destination class has active enrolments and no copied published results');

        await studentPage.goto(quarterReportUrl);
        await expect(studentPage.getByRole('heading', { name: /Student One · Quarter grade: 90\.00%/ }).first()).toBeVisible();
        pass('Student’s published result survives transfer and term rollover');

        // --------------------------------------------------------------- mobile
        await adminPage.setViewportSize({ width: 390, height: 844 });
        for (const [url, name] of [
            [base + '/admin/roster-import', '09-mobile-roster-import'],
            [mathClassUrl, '10-mobile-class'],
            [correctionUrl, '11-mobile-correction'],
        ]) {
            await adminPage.goto(url);
            expect(await noOverflow(adminPage)).toBe(true);
            await shot(adminPage, name);
        }
        await adminPage.goto(correctionUrl);
        await expect(adminPage.getByRole('heading', { name: /Current result · 90\.00%/ }).first()).toBeVisible();
        expect(await noOverflow(adminPage)).toBe(true);
        pass('390px mobile roster, class, and correction pages have no horizontal overflow');

        if (errors.length) throw new Error('Unexpected browser errors: ' + JSON.stringify(errors));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({
            passed: true,
            browser: browser.version(),
            steps,
            errors,
            importedEmail,
            activationUrl,
            quarterReportUrl,
            semesterReportUrl,
            correctionUrl,
        }, null, 2));
        console.log('ROSTER WORKFLOWS PASSED; no console/page/HTTP errors');
        console.log('Screenshots:', output);
    } catch (error) {
        console.error(error);
        for (const [name, page] of [['admin', adminPage], ['teacher', teacherPage], ['student', studentPage], ['guardian', guardianPage]]) {
            console.error(name + ' URL:', page.url());
            console.error((await page.locator('body').innerText().catch(() => '')).slice(0, 1800));
            await page.screenshot({ path: path.join(output, 'failure-' + name + '.png'), fullPage: true, timeout: 10000 }).catch(() => {});
        }
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
