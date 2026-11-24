// Fresh isolated seeded database only; system Chrome + @playwright/test required.
const { chromium, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.GRADEBOOK_URL || 'http://127.0.0.1:8066';
const output = path.resolve(__dirname, '../../storage/app/verification/quiz-transfer');
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const teacher = await (await browser.newContext({ viewport: { width: 1440, height: 1050 } })).newPage();
    const student = await (await browser.newContext({ viewport: { width: 1440, height: 1050 } })).newPage();
    const errors = [];
    const steps = [];
    const pass = text => { steps.push(text); console.log('PASS ' + text); };
    const shot = (page, name) => page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
    for (const page of [teacher, student]) {
        page.setDefaultTimeout(15000);
        page.setDefaultNavigationTimeout(20000);
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
        page.on('response', response => { if (response.status() >= 400) errors.push(`${response.status()} ${response.url()}`); });
    }
    async function login(page, role, identifier) {
        await page.goto(`${base}/login/${role}`);
        await page.locator(role === 'student' ? '#student-number' : '#email').fill(identifier);
        await page.locator('#password').fill('password');
        await page.getByRole('button', { name: `Sign in as ${role}`, exact: true }).click();
        await page.waitForURL(role === 'teacher' ? '**/dashboard' : '**/results');
    }
    try {
        await login(teacher, 'teacher', 'teacher@test.com');
        await teacher.goto(base + '/learning/classes/1');
        await teacher.getByRole('link', { name: 'Create quiz', exact: true }).click();
        await teacher.getByLabel('Quiz title', { exact: true }).fill('Imported cell quiz');
        await teacher.getByLabel('Duration (minutes)', { exact: true }).fill('5');
        for (const [index, question] of [
            { prompt: 'Where is DNA stored?', choices: ['Nucleus', 'Membrane', 'Wall', 'Vacuole'], correct: '0' },
            { prompt: 'Which is a plant?', choices: ['Cat', 'Fern', 'Dog', 'Bird'], correct: '1' },
        ].entries()) {
            if (index) await teacher.getByRole('button', { name: 'Add question', exact: true }).click();
            await teacher.locator(`[name="questions[${index}][prompt]"]`).fill(question.prompt);
            for (const [choice, text] of question.choices.entries()) await teacher.locator(`[name="questions[${index}][choices][${choice}]"]`).fill(text);
            await teacher.locator(`[name="questions[${index}][correct]"]`).selectOption(question.correct);
        }
        await teacher.getByRole('button', { name: 'Save quiz', exact: true }).click();
        await teacher.getByRole('button', { name: 'Publish quiz', exact: true }).click();
        const reviewUrl = await teacher.getByRole('link', { name: 'Review attempts', exact: true }).getAttribute('href');
        await login(student, 'student', 'S-1001');
        await student.goto(base + '/learning/classes/1');
        await student.getByRole('button', { name: 'Start / resume quiz', exact: true }).click();
        await student.getByLabel('Nucleus', { exact: true }).check();
        await student.getByLabel('Cat', { exact: true }).check();
        await student.getByRole('button', { name: 'Submit quiz', exact: true }).click();
        await expect(student.getByText('Your result is waiting for teacher release.', { exact: true })).toBeVisible();
        await teacher.goto(reviewUrl);
        await teacher.getByRole('button', { name: 'Release result', exact: true }).click();
        await expect(teacher.getByText('Result released to student.', { exact: true })).toBeVisible();
        pass('Teacher releases the student’s 1/2 quiz score');

        await teacher.goto(base + '/classes/1/quarters');
        await teacher.getByLabel('Quarter', { exact: true }).selectOption({ label: 'Q1' });
        await teacher.getByRole('button', { name: 'Open quarter', exact: true }).click();
        await teacher.waitForURL(/\/quarter-gradebooks\/\d+$/);
        const bookUrl = teacher.url();
        await teacher.locator('#weight-general').fill('0');
        await teacher.locator('#weight-quiz').fill('100');
        await teacher.getByRole('button', { name: 'Save weights', exact: true }).click();
        await expect(teacher.getByText('Category weights saved.', { exact: true })).toBeVisible();
        await teacher.goto(reviewUrl);
        await teacher.getByRole('link', { name: 'Transfer released scores', exact: true }).click();
        await teacher.getByLabel('Draft quarter', { exact: true }).selectOption({ label: 'Q1' });
        await teacher.getByRole('button', { name: 'Preview transfer', exact: true }).click();
        const previewUrl = teacher.url();
        await expect(teacher.getByRole('heading', { name: 'Transfer preview · Q1', exact: true })).toBeVisible();
        const ownPreview = teacher.getByRole('row').filter({ has: teacher.getByRole('rowheader', { name: 'Student One', exact: true }) });
        await expect(ownPreview).toContainText('Would import');
        await expect(ownPreview).toContainText('1 / 2');
        await expect(teacher.getByRole('row').filter({ has: teacher.getByRole('rowheader', { name: 'Student Two', exact: true }) })).toContainText('No attempt');
        await shot(teacher, '01-teacher-preview');
        await teacher.goto(bookUrl);
        await expect(teacher.getByRole('heading', { name: 'Imported cell quiz', exact: true })).toHaveCount(0);
        await teacher.goto(previewUrl);
        await teacher.getByRole('button', { name: 'Confirm import', exact: true }).click();
        await expect(teacher.getByText('1 imported · 1 skipped', { exact: true })).toBeVisible();
        await shot(teacher, '02-import-results');
        pass('Read-only preview shows released roster scores; explicit import creates one Quizzes assessment and leaves missing student ungraded');

        await teacher.getByRole('button', { name: 'Import again safely', exact: true }).click();
        await expect(teacher.getByText('0 imported · 2 skipped', { exact: true })).toBeVisible();
        await expect(teacher.getByText('Already imported', { exact: true })).toBeVisible();
        await teacher.getByRole('link', { name: 'Open draft gradebook', exact: true }).click();
        const assessment = teacher.locator('section').filter({ has: teacher.getByRole('heading', { name: 'Imported cell quiz', exact: true }) });
        await expect(teacher.getByRole('heading', { name: 'Imported cell quiz', exact: true })).toHaveCount(1);
        await expect(assessment.getByLabel('Score for Student One', { exact: true })).toHaveValue('1');
        await expect(assessment.getByLabel('Score for Student Two', { exact: true })).toHaveValue('');
        await shot(teacher, '03-draft-gradebook');
        // A classmate without a quiz attempt is explicitly graded by the teacher, not auto-filled.
        await assessment.getByLabel('Score for Student Two', { exact: true }).fill('2');
        await assessment.getByRole('button', { name: 'Save scores', exact: true }).click();
        await expect(teacher.getByText('Quarter scores saved.', { exact: true })).toBeVisible();
        await student.goto(base + '/my-grade-reports');
        await expect(student.getByText('No published quarter grades yet.', { exact: true })).toBeVisible();
        await teacher.getByRole('button', { name: 'Publish quarter', exact: true }).click();
        await teacher.getByRole('link', { name: 'Published breakdown', exact: true }).click();
        await teacher.waitForURL(/\/quarter-results\/\d+$/);
        const quarterReport = teacher.url();
        pass('Duplicate import is a no-op; linked draft assessment contains 1/2 and teacher completes the missing classmate score before publication');

        await student.goto(quarterReport);
        await expect(student.getByRole('heading', { name: 'Student One · Quarter grade: 50.00%', exact: true })).toBeVisible();
        await expect(student.getByRole('cell', { name: '1 / 2', exact: true })).toBeVisible();
        await expect(student.locator('body')).not.toContainText('Student Two');
        await student.getByText('Quizzes · Individual scores', { exact: true }).click();
        await expect(student.getByText('Imported cell quiz', { exact: true })).toBeVisible();
        await shot(student, '04-student-published-grade');
        await student.setViewportSize({ width: 390, height: 844 });
        expect(await student.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await shot(student, '05-student-mobile');
        pass('Student sees own published 50.00% quarter grade and imported quiz breakdown; mobile fits');
        if (errors.length) throw new Error(JSON.stringify(errors));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({ passed: true, browser: browser.version(), steps, errors, score: '1 / 2', quarterGrade: '50.00' }, null, 2));
        console.log('QUIZ TRANSFER FLOW PASSED; no console/page/HTTP errors');
        console.log('Screenshots:', output);
    } catch (error) {
        console.error(error);
        console.error('Teacher URL:', teacher.url(), 'Student URL:', student.url());
        await teacher.screenshot({ path: path.join(output, 'failure-teacher.png'), timeout: 10000 }).catch(() => {});
        await student.screenshot({ path: path.join(output, 'failure-student.png'), timeout: 10000 }).catch(() => {});
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
