// Full release acceptance: one fresh seeded DB, one Chrome run, four cookie jars.
// No SQL fixtures or reuse of previously verified milestone databases.
const { chromium, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.GRADEBOOK_URL || 'http://127.0.0.1:8056';
const output = path.resolve(__dirname, '../../storage/app/verification/release');
const password = 'ReleasePass123!'; // Local acceptance-demo credentials only.
fs.mkdirSync(output, { recursive: true });

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const pages = {};
    const contexts = {};
    const errors = [];
    const expectedDeniedUrls = new Set();
    const expectedDenials = [];
    const steps = [];
    const startedAt = new Date().toISOString();
    const pass = message => { steps.push(message); console.log('PASS ' + message); };
    const shot = (page, name) => page.screenshot({
        path: path.join(output, name + '.png'), fullPage: true,
        mask: [page.locator('#activation-url'), page.locator('#guardian-access-url')],
    });
    async function login(page, role, identifier, secret = password) {
        await page.goto(`${base}/login/${role}`);
        await page.locator(role === 'student' ? '#student-number' : '#email').fill(identifier);
        await page.locator('#password').fill(secret);
        await page.getByRole('button', { name: role === 'admin' ? 'Sign in as administrator' : `Sign in as ${role}`, exact: true }).click();
        await page.waitForURL(role === 'admin' ? '**/admin/dashboard' : role === 'teacher' ? '**/dashboard' : '**/results');
    }
    async function activate(page, url, role) {
        await page.goto(url);
        await page.getByRole('heading', { name: 'Activate your account', exact: true }).waitFor();
        await page.locator('#password').fill(password);
        await page.locator('#password_confirmation').fill(password);
        await page.getByRole('button', { name: 'Activate account', exact: true }).click();
        await page.waitForURL(role === 'teacher' ? '**/dashboard' : '**/results');
        await page.getByRole('button', { name: 'Sign out', exact: true }).click();
        await page.waitForURL('**/login');
    }
    async function selectText(page, selector, text) {
        const option = page.locator(selector + ' option').filter({ hasText: text });
        await expect(option).toHaveCount(1);
        await page.locator(selector).selectOption(await option.getAttribute('value'));
    }
    async function fitsMobile(page, screenshot) {
        await page.setViewportSize({ width: 390, height: 844 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await shot(page, screenshot);
        await page.setViewportSize({ width: 1440, height: 1050 });
    }
    try {
        for (const name of ['admin', 'teacher', 'student', 'guardian']) {
            const context = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
            const page = await context.newPage();
            page.setDefaultTimeout(15000);
            page.setDefaultNavigationTimeout(20000);
            page.on('pageerror', e => errors.push(`${name}: ${e.message}`));
            page.on('response', r => {
                if (r.status() < 400) return;
                if (name === 'guardian' && r.status() === 403 && expectedDeniedUrls.has(r.url())) {
                    expectedDenials.push({ url: r.url(), status: r.status() });
                } else errors.push(`${name}: HTTP ${r.status()} ${new URL(r.url()).pathname.replace(/\/(activate|access)\/[^/]+/, '/$1/[redacted]')}`);
            });
            page.on('console', m => {
                if (m.type() !== 'error') return;
                const location = m.location().url;
                if (name === 'guardian' && /403/.test(m.text()) && expectedDeniedUrls.has(location || page.url())) return;
                errors.push(`${name}: ${m.text()}`);
            });
            contexts[name] = context;
            pages[name] = page;
        }
        const { admin, teacher, student, guardian } = pages;
        await login(admin, 'admin', 'admin@test.com', 'password');

        // Academic setup is created through the admin UI, rather than inferred from seed IDs.
        await admin.goto(base + '/admin/school-years/create');
        await admin.locator('#name').fill('2031-2032');
        await admin.locator('#start_date').fill('2031-09-01');
        await admin.locator('#end_date').fill('2032-06-30');
        await admin.getByRole('button', { name: 'Create school year', exact: true }).click();
        await expect(admin.getByText('School year created.', { exact: true })).toBeVisible();
        await admin.goto(base + '/admin/semesters/create');
        await selectText(admin, '#school_year_id', '2031-2032');
        await admin.locator('#name').fill('Release Semester');
        await admin.getByRole('button', { name: 'Create semester', exact: true }).click();
        await expect(admin.getByText('Semester created.', { exact: true })).toBeVisible();
        for (const name of ['Q1', 'Q2']) {
            await admin.goto(base + '/admin/quarters/create');
            await selectText(admin, '#semester_id', 'Release Semester');
            await admin.locator('#name').fill(name);
            await admin.getByRole('button', { name: 'Create quarter', exact: true }).click();
            await expect(admin.getByText('Quarter created.', { exact: true })).toBeVisible();
        }
        await admin.goto(base + '/admin/sections/create');
        await admin.locator('#name').fill('Release Section');
        await admin.locator('#program_level').fill('Grade 10');
        await selectText(admin, '#school_year_id', '2031-2032');
        await selectText(admin, '#semester_id', 'Release Semester');
        await selectText(admin, '#quarter_id', 'Q1 · Release Semester');
        await admin.getByRole('button', { name: 'Create section', exact: true }).click();
        await expect(admin.getByText('Section created.', { exact: true })).toBeVisible();

        await admin.goto(base + '/admin/teachers');
        await admin.locator('#teacher-name').fill('Release Teacher');
        await admin.locator('#teacher-email').fill('release.teacher@example.test');
        await admin.getByRole('button', { name: 'Create teacher account', exact: true }).click();
        const teacherActivation = await admin.locator('#activation-url').inputValue();
        await admin.goto(base + '/admin/students');
        await admin.locator('#student-name').fill('Release Student');
        await admin.locator('#student-email').fill('release.student@example.test');
        await admin.locator('#student-number').fill('R-1001');
        await admin.getByRole('button', { name: 'Create student account', exact: true }).click();
        const studentActivation = await admin.locator('#activation-url').inputValue();
        await admin.goto(base + '/admin/classes');
        await admin.locator('#class-name').fill('Release Science');
        await admin.locator('#class-code').fill('RELEASE-101');
        await selectText(admin, '#class-semester', 'Release Semester');
        await selectText(admin, '#class-section', 'Release Section');
        await admin.getByRole('button', { name: 'Create class', exact: true }).click();
        await admin.waitForURL(/\/admin\/classes\/\d+$/);
        const classId = admin.url().split('/').pop();
        const learningUrl = `${base}/learning/classes/${classId}`;
        const quarterIndex = `${base}/classes/${classId}/quarters`;
        await selectText(admin, '#teacher-id', 'Release Teacher');
        await admin.getByRole('button', { name: 'Save assignment', exact: true }).click();
        await expect(admin.getByText('Teacher assignment updated.', { exact: true })).toBeVisible();
        // Include a classmate to exercise own-result privacy throughout publication.
        for (const name of ['Release Student', 'Student One']) {
            await selectText(admin, '#student-id', name);
            await admin.getByRole('button', { name: 'Enroll student', exact: true }).click();
            await expect(admin.getByText('Student enrolled in this class.', { exact: true })).toBeVisible();
        }
        await shot(admin, '01-admin-provisioning-assignment');
        await activate(teacher, teacherActivation, 'teacher');
        await login(teacher, 'teacher', 'release.teacher@example.test');
        await expect(teacher.locator('.course-card')).toHaveCount(1);
        await expect(teacher.locator('.course-card')).toContainText('Release Science');
        await activate(student, studentActivation, 'student');
        await login(student, 'student', 'R-1001');
        await expect(student.locator('.course-card')).toHaveCount(1);
        await expect(student.locator('.course-card')).toContainText('Release Science');
        pass('Admin creates academic setup, provisions accounts, assigns/enrolls; new teacher/student activate and sign in');

        await teacher.goto(learningUrl);
        await teacher.getByRole('link', { name: 'Create lesson', exact: true }).click();
        await teacher.getByLabel('Lesson title', { exact: true }).fill('Release cells lesson');
        await teacher.getByLabel('Lesson content', { exact: true }).fill('The nucleus stores DNA. A fern is a plant.');
        await teacher.locator('#attachment').setInputFiles({ name: 'release-notes.txt', mimeType: 'text/plain', buffer: Buffer.from('The nucleus stores DNA; a fern is a plant.') });
        await teacher.getByRole('button', { name: 'Save lesson', exact: true }).click();
        await student.goto(learningUrl);
        await expect(student.locator('body')).not.toContainText('Release cells lesson');
        await teacher.getByRole('button', { name: 'Publish lesson', exact: true }).click();
        await expect(teacher.getByText('Lesson published.', { exact: true })).toBeVisible();
        await teacher.getByRole('link', { name: 'Create quiz', exact: true }).click();
        await teacher.getByLabel('Quiz title', { exact: true }).fill('Release cell quiz');
        await teacher.getByLabel('Duration (minutes)', { exact: true }).fill('5');
        const questions = [
            { prompt: 'Where is DNA stored?', choices: ['Nucleus', 'Wall', 'Membrane', 'Vacuole'], correct: '0' },
            { prompt: 'Which is a plant?', choices: ['Cat', 'Fern', 'Dog', 'Bird'], correct: '1' },
        ];
        for (const [index, question] of questions.entries()) {
            if (index) await teacher.getByRole('button', { name: 'Add question', exact: true }).click();
            await teacher.locator(`[name="questions[${index}][prompt]"]`).fill(question.prompt);
            for (const [choice, text] of question.choices.entries()) await teacher.locator(`[name="questions[${index}][choices][${choice}]"]`).fill(text);
            await teacher.locator(`[name="questions[${index}][correct]"]`).selectOption(question.correct);
        }
        await teacher.getByRole('button', { name: 'Save quiz', exact: true }).click();
        await student.reload();
        await expect(student.locator('body')).not.toContainText('Release cell quiz');
        await teacher.getByRole('button', { name: 'Publish quiz', exact: true }).click();
        await expect(teacher.getByText('Quiz published. Questions and duration are now locked.', { exact: true })).toBeVisible();
        const reviewUrl = await teacher.getByRole('link', { name: 'Review attempts', exact: true }).getAttribute('href');
        await shot(teacher, '02-published-learning');
        await student.reload();
        await student.getByRole('link', { name: 'Release cells lesson', exact: true }).click();
        const downloadEvent = student.waitForEvent('download');
        await student.getByRole('link', { name: 'Download release-notes.txt', exact: true }).click();
        expect((await downloadEvent).suggestedFilename()).toBe('release-notes.txt');
        await student.getByRole('button', { name: 'Mark complete', exact: true }).click();
        await expect(student.getByText('Complete', { exact: true })).toBeVisible();
        await student.getByRole('button', { name: 'Start / resume quiz', exact: true }).click();
        await student.waitForURL(/\/attempts\/\d+$/);
        const attemptUrl = student.url();
        expect(await student.content()).not.toContain('[correct]');
        await student.getByLabel('Nucleus', { exact: true }).check();
        await student.getByRole('button', { name: 'Save answers', exact: true }).click();
        await expect(student.getByLabel('Nucleus', { exact: true })).toBeChecked();
        await student.getByLabel('Fern', { exact: true }).check();
        await student.getByRole('button', { name: 'Submit quiz', exact: true }).click();
        await expect(student.getByText('Quiz submitted.', { exact: true })).toBeVisible();
        await expect(student.getByText('Your result is waiting for teacher release.', { exact: true })).toBeVisible();
        await expect(student.getByText('Your score:', { exact: false })).toHaveCount(0);
        await shot(student, '03-quiz-submitted-score-hidden');
        pass('Teacher publishes lesson/private material and quiz; student completes, saves/submits, cannot see unreleased score or draft content');

        await teacher.goto(reviewUrl);
        await expect(teacher.getByRole('cell', { name: '2 / 2', exact: true })).toBeVisible();
        await teacher.getByRole('button', { name: 'Release result', exact: true }).click();
        await expect(teacher.getByText('Result released to student.', { exact: true })).toBeVisible();
        await student.goto(attemptUrl);
        await expect(student.getByRole('heading', { name: 'Your score: 2 / 2', exact: true })).toBeVisible();
        await shot(student, '04-quiz-score-released');
        pass('Teacher explicitly releases quiz result; the same student attempt now shows 2/2');

        async function openQuarter(name) {
            await teacher.goto(quarterIndex);
            await teacher.getByLabel('Quarter', { exact: true }).selectOption({ label: name });
            await teacher.getByRole('button', { name: 'Open quarter', exact: true }).click();
            await teacher.waitForURL(/\/quarter-gradebooks\/\d+$/);
        }
        async function assess(title, category, max, own, peer) {
            const create = teacher.locator('section').filter({ has: teacher.getByRole('heading', { name: 'Create quarter assessment', exact: true }) });
            await create.getByLabel('Assessment title', { exact: true }).fill(title);
            await create.getByLabel('Maximum points', { exact: true }).fill(String(max));
            await create.getByLabel('Category', { exact: true }).selectOption(category);
            await create.getByRole('button', { name: 'Create assessment', exact: true }).click();
            const section = teacher.locator('section').filter({ has: teacher.getByRole('heading', { name: title, exact: true }) });
            await section.getByLabel('Score for Release Student', { exact: true }).fill(String(own));
            await section.getByLabel('Score for Student One', { exact: true }).fill(String(peer));
            await section.getByRole('button', { name: 'Save scores', exact: true }).click();
            await expect(teacher.getByText('Quarter scores saved.', { exact: true })).toBeVisible();
        }
        await openQuarter('Q1');
        // Releasing a learning quiz must never automatically import scores into the gradebook.
        await expect(teacher.getByRole('heading', { name: 'Release cell quiz', exact: true })).toHaveCount(0);
        await teacher.locator('#weight-general').fill('40');
        await teacher.locator('#weight-quiz').fill('60');
        await teacher.getByRole('button', { name: 'Save weights', exact: true }).click();
        await expect(teacher.getByText('Category weights saved.', { exact: true })).toBeVisible();
        await assess('Release written work', 'general', 100, 0, 70);
        await assess('Release manual quiz item', 'quiz', 3, 2, 3);
        await expect(teacher.getByRole('heading', { name: 'Release Student · 40.00%', exact: true })).toBeVisible();
        await student.goto(base + '/my-grade-reports');
        await expect(student.getByText('No published quarter grades yet.', { exact: true })).toBeVisible();
        await shot(teacher, '05-quarter-weighted-draft');
        await teacher.getByRole('button', { name: 'Publish quarter', exact: true }).click();
        await teacher.getByRole('link', { name: 'Published breakdown', exact: true }).click();
        await teacher.waitForURL(/\/quarter-results\/\d+$/);
        const quarterReportUrl = teacher.url();
        await openQuarter('Q2');
        await assess('Release final work', 'general', 100, 80, 90);
        await teacher.getByRole('button', { name: 'Publish quarter', exact: true }).click();
        await teacher.goto(quarterIndex);
        await teacher.getByRole('button', { name: 'Publish semester report card', exact: true }).click();
        await teacher.waitForURL(/\/semester-reports\/\d+$/);
        const semesterReportUrl = teacher.url();
        await expect(teacher.getByRole('heading', { name: 'Release Student · Semester grade: 60.00%', exact: true })).toBeVisible();
        await shot(teacher, '06-semester-published');
        await student.goto(quarterReportUrl);
        await expect(student.getByRole('heading', { name: 'Release Student · Quarter grade: 40.00%', exact: true })).toBeVisible();
        await expect(student.getByRole('cell', { name: '66.67%', exact: true })).toBeVisible();
        await expect(student.locator('body')).not.toContainText('Student One');
        await student.goto(semesterReportUrl);
        await expect(student.getByRole('heading', { name: 'Release Student · Semester grade: 60.00%', exact: true })).toBeVisible();
        await expect(student.locator('body')).not.toContainText('Student One');
        await shot(student, '07-student-own-semester');
        await fitsMobile(student, '08-student-mobile');
        pass('Teacher manually records weighted quarter grades, publishes Q1 40.00%, Q2 80.00%, semester 60.00%; student sees only own reports');

        await admin.goto(base + '/admin/guardians');
        await admin.getByLabel('Guardian name', { exact: true }).fill('Release Guardian');
        await admin.getByLabel('Contact email', { exact: true }).fill('release.guardian@example.test');
        await admin.getByLabel('Release Student · R-1001', { exact: true }).check();
        await admin.getByRole('button', { name: 'Create guardian', exact: true }).click();
        await admin.waitForURL(/\/admin\/guardians\/\d+$/);
        const guardianAdminUrl = admin.url();
        await admin.getByLabel('Access duration (days)', { exact: true }).fill('7');
        await admin.getByRole('button', { name: 'Issue / renew access link', exact: true }).click();
        const guardianAccessUrl = await admin.locator('#guardian-access-url').inputValue();
        await shot(admin, '09-admin-guardian-link-masked');
        await guardian.goto(guardianAccessUrl);
        await guardian.getByRole('button', { name: 'Open guardian portal', exact: true }).click();
        await guardian.waitForURL(/\/guardian\/?$/);
        await expect(guardian.locator('#linked-student option')).toHaveCount(1);
        await expect(guardian.locator('#linked-student')).toContainText('Release Student');
        await guardian.getByRole('link', { name: 'View published report card', exact: true }).click();
        await guardian.waitForURL(/\/guardian\/students\/\d+\/reports\/\d+$/);
        const guardianReportUrl = guardian.url();
        await expect(guardian.getByRole('heading', { name: 'Release Student · Semester grade: 60.00%', exact: true })).toBeVisible();
        await expect(guardian.locator('body')).not.toContainText('Student One');
        await shot(guardian, '10-guardian-own-card');
        await fitsMobile(guardian, '11-guardian-mobile');
        pass('Admin copies guardian link; separate read-only guardian session sees the same linked-student 60.00% card; mobile fits');

        await admin.goto(guardianAdminUrl);
        await admin.getByRole('button', { name: 'Revoke guardian access', exact: true }).click();
        await expect(admin.getByText('Guardian access revoked. All existing guardian sessions are blocked.', { exact: true })).toBeVisible();
        expectedDeniedUrls.add(guardianReportUrl);
        expectedDeniedUrls.add(base + '/guardian');
        expectedDeniedUrls.add(base + '/guardian/');
        expect((await guardian.goto(guardianReportUrl)).status()).toBe(403);
        await expect(guardian.getByRole('heading', { name: 'Guardian access unavailable', exact: true })).toBeVisible();
        await expect(guardian.locator('body')).not.toContainText('60.00%');
        await shot(guardian, '12-guardian-existing-session-revoked');
        expect((await guardian.goto(base + '/guardian')).status()).toBe(403);
        await student.reload();
        await expect(student.getByRole('heading', { name: 'Release Student · Semester grade: 60.00%', exact: true })).toBeVisible();
        pass('Admin revokes guardian; existing session is denied on direct report and home (403), while student session remains valid');

        if (errors.length) throw new Error('Unexpected browser errors: ' + JSON.stringify(errors));
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({
            passed: true, startedAt, finishedAt: new Date().toISOString(), base,
            browser: await browser.version(), steps, errors, expectedDenials,
            classId, quizScore: '2 / 2', quarterGrades: ['40.00', '80.00'], semesterGrade: '60.00',
        }, null, 2));
        console.log('RELEASE WALKTHROUGH PASSED; no unexpected console/page/HTTP errors; two revocation 403s expected');
        console.log('Evidence:', output);
    } catch (error) {
        console.error(error);
        for (const [name, page] of Object.entries(pages)) {
            // Do not print activation or guardian access URLs / bearer credentials.
            console.error(name + ' path:', new URL(page.url()).pathname.replace(/\/(activate|access)\/[^/]+/, '/$1/[redacted]'));
            await page.screenshot({ path: path.join(output, 'failure-' + name + '.png'), timeout: 10000,
                mask: [page.locator('#activation-url'), page.locator('#guardian-access-url')],
            }).catch(() => {});
        }
        fs.writeFileSync(path.join(output, 'result.json'), JSON.stringify({ passed: false, startedAt, finishedAt: new Date().toISOString(), steps, errors }, null, 2));
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})();
