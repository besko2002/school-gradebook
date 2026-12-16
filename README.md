# School Gradebook

A school-managed Laravel/Blade portal on native PHP 8.4 and PostgreSQL 16.
The shared UI follows HR Management's warm-paper, bold-outline Wink theme.

- Admins provision accounts, issue single-use activation links, set up academic
  terms, assign teachers, and enroll students.
- Assigned teachers publish lessons and private learning materials, author timed
  multiple-choice quizzes, review attempts, and explicitly release quiz results.
- Enrolled students complete published lessons, save/submit their own timed
  attempts, and see quiz scores only after teacher release.
- Existing assessment score-entry/publication and published-grade totals remain
  unchanged. Quiz release does **not** create or publish gradebook scores.
- Quarter gradebooks support category weighting and immutable publication.
  Students can view their own published quarter breakdowns and subject-level
  semester report cards from **Published reports**.
- Admin-linked guardians use a separate, read-only session to see only linked
  students' published semester cards. Revocation blocks existing sessions.
- Assigned teachers can explicitly preview and import released quiz scores into
  one linked draft-quarter assessment. Nothing imports automatically.


Install the browser test dependency from the repository root before running any browser checks:

```sh
npm install --prefix .browser-tests --no-save --no-package-lock @playwright/test@1.65.1
```

| Teacher dashboard | Course gradebook | Student view |
|---|---|---|
| ![Teacher dashboard](docs/screenshots/teacher-dashboard.png) | ![Course gradebook](docs/screenshots/class-gradebook.png) | ![Student view](docs/screenshots/student-dashboard.png) |

## Run locally with Docker

From the repository root, start Docker and choose a project name for the demo.
Create the environment file once so the database password and application key
stay the same across restarts.

```sh
umask 077
if [ ! -f .env.docker ]; then
  printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\nGRADEBOOK_PORT=8086\n' \
    "$(openssl rand -base64 32)" "$(openssl rand -hex 24)" > .env.docker
fi
docker compose --env-file .env.docker -p gradebook-demo up -d --build --wait
docker compose --env-file .env.docker -p gradebook-demo exec -T app \
  php artisan migrate --seed --force
```

Open `http://127.0.0.1:8086/login`. Use the same form with an email address. The demo teacher is `teacher@test.com` and
the demo student is `student1@test.com`. Both use the password `password`. The seed command
is for a local demo database. PostgreSQL and uploaded files persist in separate
Docker volumes. To stop the demo and keep its data, run
`docker compose --env-file .env.docker -p gradebook-demo down`.

The school gradebook GitHub Actions workflow builds this Docker image, runs the
feature suite against an isolated PostgreSQL database, and compiles the Blade
templates on gradebook pull requests and updates to `main`.

## Explicit released-quiz score transfer

1. Open the quiz's class → **Quarter gradebooks** and open the intended quarter.
   It must be a draft quarter in that class's resolved semester. Configure the
   grading policy as usual; import does not change category weights.
2. From **Lessons & quizzes → Review attempts**, release the desired submitted
   quiz results. Then choose **Transfer released scores**.
3. Select an open draft quarter and choose **Preview transfer**. Preview is
   read-only: it creates no assessment or scores. It shows each student's current
   gradebook score, released quiz points, and planned action or skip reason.
4. Choose **Confirm import**. If at least one row is eligible, the first
   confirmation creates one linked assessment in **Quizzes**, with maximum points
   equal to the quiz's question count. Later imports reuse that same assessment.
   One quiz cannot create another assessment in a different quarter, so retries
   cannot double-count it. If no row is eligible, confirmation writes nothing:
   no assessment is created, the quiz stays unlinked to the quarter, and the
   results still list every row's skip reason. This recheck also covers a preview
   that went stale before confirmation. Release a score or fix the roster, then
   import again.
5. Review the **Import results** table and imported/skipped counts. Released,
   submitted scores fill only untouched, ungraded assessment-roster rows. **Zero
   is graded**, not missing. Missing or unreleased attempts remain ungraded;
   attempts outside the assessment roster are listed as skipped and never enrolled
   or given new grade rows by the importer.
6. **Import again safely** can fill newly released scores in still-untouched blank
   rows. Existing scores, previously imported rows and manual changes are never
   overwritten. Manual clearing back to blank is recorded and preserved too.
   Saving an unchanged blank alongside another student's score does not mark that
   blank as a manual override. A teacher can still edit scores normally; there is
   deliberately no force-overwrite/reset-manual-override import option.
7. Open the draft gradebook, complete any remaining scores manually or release
   further quiz attempts and reimport. Check the **Quizzes category weight** before
   publishing. For a quiz-only quarter, set Quizzes to 100 and other categories to
   zero. Existing quarter completeness and publication rules still apply.

The linked assessment's title can be edited, but its Quizzes category and maximum
points stay tied to the quiz. Import does not move an assessment between quarters,
release a quiz result, publish a quarter, or rewrite a report card. The preview is
advisory: confirmation rechecks current permissions, semester, publication status,
roster rows and scores under the normal **class → quarter gradebook → assessment**
locks. Source attempt rows are then locked/read. Published quarters reject even a
repeat import, and existing immutable quarter/semester snapshots remain unchanged.

The additive migration `2026_11_26_000001_link_quiz_gradebook_transfers` adds a unique
nullable `assessments.source_quiz_id` and grade-level imported-attempt/import-time/
import-actor/manual-edit markers. No historical scores or report JSON are backfilled
or recalculated. Existing web/API score-entry paths mark manual edits as well.
Apply it to an existing database with `php artisan migrate`, never `migrate:fresh`.

**Pre-migration blank scores:** the manual-edit marker did not exist before this
migration. A score that a teacher intentionally cleared before upgrading has no
marker, so it may look like an untouched blank and be filled by the first import.
Review each draft quarter before importing. To protect a cleared row after
migration, enter a valid score and save the gradebook, then clear that score and
save again. Saving an already blank row does not record a manual edit. Without
the marker, the first import may fill the row from a released attempt.

### Transfer verification

**92 tests / 762 assertions passed**, including all original 79. Coverage includes
zero-eligible no-op imports, zero scores, missing/unreleased attempts, out-of-roster
attempts, manual edits and clearing, newly released attempts, stale previews,
duplicate imports, legacy web/API edits, wrong-class/wrong-semester access,
reassignment, pinned assessment metadata, empty rosters and published-quarter/
report-card protection. An independent
PostgreSQL connection confirms that import holds the same quarter lock used by
score editing and publication. PHP lint: **96 files**; **118 routes** and Blade
compilation pass.

Fresh install/browser DB: `gradebook_quiz_transfer_verify`. A separate upgraded
copy of the release database (`gradebook_quiz_transfer_upgrade`) retains matching
before/after fingerprints for existing accounts, classes, enrollments, assessment
and grade values, quizzes/attempts and immutable quarter/semester publications.
The original development and release demo databases were not migrated or reset.

Exact verification commands (native PHP 8.4 / PostgreSQL 16; create new isolated
DB names if occupied):

```sh
export PATH="/opt/homebrew/bin:$PATH"
php vendor/bin/pest --colors=never
find app routes database config tests -name '*.php' -print0 | xargs -0 -n1 php -l
php artisan route:list
php artisan view:cache
php artisan view:clear

createdb -O gradebook gradebook_quiz_transfer_verify
DB_DATABASE=gradebook_quiz_transfer_verify php artisan migrate --seed --force
APP_ENV=local DB_DATABASE=gradebook_quiz_transfer_verify \
  APP_URL=http://127.0.0.1:8066 CACHE_STORE=file \
  CACHE_PREFIX=quiz_transfer_verify SESSION_DRIVER=file \
  php artisan serve --host=127.0.0.1 --port=8066
# Another terminal, from school-gradebook (system Chrome required):
GRADEBOOK_URL=http://127.0.0.1:8066 \
  NODE_PATH=.browser-tests/node_modules \
  node tests/browser/quiz-transfer.cjs
```

The Pest command uses the dedicated `gradebook_test` DB from `phpunit.xml`.
`APP_KEY` and database credentials come from the local, git-ignored `.env.testing`
file or the environment, not from committed test configuration. Chrome uses
separate teacher/student contexts:
release **1/2** → preview without writes → import → duplicate import adds nothing →
confirm 1/2 in the draft gradebook and missing classmate still blank → manually
complete the classmate score → publish → student sees own **50.00%** grade and quiz
breakdown. Mobile fits; no console/page/HTTP errors. Evidence:
`storage/app/verification/quiz-transfer/` (five screenshots and `result.json`).
Demo: `http://127.0.0.1:8066/login`, teacher `teacher@test.com` / `password`, student
`student1@test.com` (student number `S-1001`) / `password`. The quarter is published at the end, so reimport is blocked
as intended. Use another fresh seeded isolated database for a repeat walkthrough.

Upgrade preservation commands (COPY only; supply local PostgreSQL credentials via
`PGPASSWORD` or `.pgpass`, never commit them):

```sh
createdb -O gradebook gradebook_quiz_transfer_upgrade
pg_dump --no-owner --no-privileges gradebook_release_verify | \
  psql -h 127.0.0.1 -U gradebook \
  -d gradebook_quiz_transfer_upgrade -q -v ON_ERROR_STOP=1
psql -d gradebook_quiz_transfer_upgrade -At -f tests/quiz-transfer-fingerprints.sql > before.txt
DB_DATABASE=gradebook_quiz_transfer_upgrade php artisan migrate --force
psql -d gradebook_quiz_transfer_upgrade -At -f tests/quiz-transfer-fingerprints.sql > after.txt
diff -u before.txt after.txt
```

Fingerprint comparison excludes only the newly added nullable columns; all old
values and publication records must match. Actual logs are in the approved
OpenCode temporary directory. **No blockers found.** Automatic/background quiz
transfer remains disabled: this feature always requires explicit teacher action.

## First release: integrated acceptance (79-test checkpoint)

**All four milestones passed together on a fresh database, not on copies of the
individual milestone demos.** The release walkthrough is
[`tests/browser/release.cjs`](tests/browser/release.cjs). It creates its own school
year, semester, quarters, section, class, teacher, student, learning content,
quarter grades and guardian through the UI. Only the bootstrap admin and an
additional classmate come from seeding. No SQL fixtures are injected into Chrome.

### Native setup and exact verification commands

Verified environment: **PHP 8.4.28**, `pdo_pgsql` and `bcmath`, **PostgreSQL 16.16**,
Composer, Node.js, installed Google Chrome and `@playwright/test`. On Apple Silicon,
Homebrew's PHP/PostgreSQL executables are under `/opt/homebrew/bin` (versioned
installations may instead need `/opt/homebrew/opt/php@8.4/bin` and
`/opt/homebrew/opt/postgresql@16/bin` in PATH). No Docker or frontend build is needed.

From the repository root, use an existing configured `.env` without changing its
development DB settings. For a new checkout, follow **Run locally** below first:
install Composer dependencies, create `.env`, set its DB credentials and generate
an application key only if it is empty. PostgreSQL must be running. The commands
below use the local `gradebook` role; if it does not exist, create it with
`createuser --pwprompt gradebook` and configure matching `.env` credentials.

**Create a new isolated database. Never substitute a school/development database
in these destructive test/reset commands.** `createdb` must succeed; if the name
already exists, choose a new name rather than continuing against unknown data.
Pest uses `RefreshDatabase` and a concurrency test truncates test fixtures. The
explicit `DB_DATABASE` environment variable overrides `.env`/`phpunit.xml` for
this run. The read-only connection check must print `gradebook_release_verify`
before running Pest. There is no server running against it during the tests.

```sh
export PATH="/opt/homebrew/bin:$PATH"
composer validate --no-check-publish
composer check-platform-reqs
find app routes database config tests -name '*.php' -print0 | xargs -0 -n1 php -l
php artisan route:list
node --check tests/browser/release.cjs

createdb -O gradebook gradebook_release_verify
DB_DATABASE=gradebook_release_verify php artisan migrate:fresh --seed --force
DB_DATABASE=gradebook_release_verify APP_ENV=testing \
  php artisan tinker --execute="dump(DB::connection()->getDatabaseName());"
DB_DATABASE=gradebook_release_verify php vendor/bin/pest --colors=never

# Pest removes its fixtures. Recreate/seed the SAME isolated DB for the UI run:
DB_DATABASE=gradebook_release_verify php artisan migrate:fresh --seed --force
php artisan view:cache
php artisan view:clear

APP_ENV=local DB_DATABASE=gradebook_release_verify \
  APP_URL=http://127.0.0.1:8056 CACHE_STORE=file \
  CACHE_PREFIX=release_verify_isolated SESSION_DRIVER=file \
  php artisan serve --host=127.0.0.1 --port=8056
```

In a second terminal, also from the repository root:

```sh
GRADEBOOK_URL=http://127.0.0.1:8056 \
  NODE_PATH=.browser-tests/node_modules \
  node tests/browser/release.cjs
```

The script uses installed Google Chrome (`channel: 'chrome'`).
The single run uses four independent cookie jars for admin, teacher, student and
guardian, all talking to **the same `gradebook_release_verify` database**. Use a
fresh seeded isolated database for a rerun: fixed demo identifiers intentionally
do not overwrite or delete existing accounts. Stop the test server before resetting.
Do not rerun Pest after the walkthrough if you want to keep its demo records.

### Demo sign-in details

The preview is **http://127.0.0.1:8056/login**. Before the walkthrough, only seeded
accounts exist. After it passes:

| Account | Identifier | Password / access |
| --- | --- | --- |
| Admin | `admin@test.com` | `password` (seeded bootstrap admin) |
| Teacher | `release.teacher@example.test` | `ReleasePass123!` (provisioned and activated by walkthrough) |
| Student | `release.student@example.test` (student number `R-1001`) | `ReleasePass123!` (Release Student; sign-in uses email) |
| Guardian | `release.guardian@example.test` | No password. Admin → Guardians → Release Guardian → Issue / renew access link. |

The guardian's original link is consumed and its session is deliberately **revoked
at the end** of acceptance. Renew it in the admin portal to try the guardian demo;
do not expect the old URL to work. `RELEASE-101` / **Release Science** belongs to
**Release Semester**, with Q1/Q2 and the newly provisioned teacher/student.
The seeded `teacher@test.com` and students `student1@test.com`–`student3@test.com` (`S-1001`–`S-1003`) still use `password`.
All these credentials and fixture data are **local demos only**, never production.

### Combined verification results

- **79 Pest tests / 642 assertions passed**, retaining the complete baseline.
  PHP lint: **92 files**. Routes: **116**. All **17 migrations** and seeding passed.
  Blade compilation, Composer validation/platform checks and browser-script syntax
  passed on native PHP/PostgreSQL.
- One headless system-Chrome walkthrough (Chrome **157.0.8103.79**) passed all four
  milestones: admin provisions/assigns/enrolls → teacher/student activate and sign
  in with their role-specific identifiers → teacher publishes lesson/private
  material and a two-question quiz → student downloads/completes the lesson,
  saves/submits and **cannot see the score before release** → teacher releases →
  student sees **2/2**.
- Teacher separately records quarter scores with a real zero and 40/60 category
  weights. Q1 publishes at **40.00%**, Q2 at **80.00%**, and the semester card at
  **60.00%**. Students cannot see draft quarter results or their classmate's entry.
  Quiz result release does **not** automatically create gradebook items.
- Admin links a guardian to the newly provisioned student; the separate guardian
  session sees the same published **60.00%** card. Admin revocation then makes that
  existing session receive **403** on both its original report URL and portal home.
  The student's independent session remains valid. Both 390px mobile layouts fit.
- **No unexpected console, page or HTTP errors**. The two explicit revocation 403s
  are expected and recorded. No application workflow fixes were needed; the new
  release script and this README capture a reproducible combined regression check.
- Development DB counts/fingerprints for users, classes, enrollments, assessments
  and grades match before/after. No development data, `.env`, or existing account
  passwords were changed. All resets were explicitly scoped to the release DB.

Evidence: **12 screenshots** and `result.json` in
`storage/app/verification/release/`. The JSON records pass/fail, Chrome version,
steps and expected denials, without activation/access tokens. Sensitive link
fields are masked in screenshots. CLI logs and before/after development checks
are in the approved OpenCode temporary directory. **No acceptance blockers found.**

### Deployment boundary

This is a verified local release candidate, not a production deployment or a
load/penetration test. Before deployment, back up the real DB/private materials,
retain its existing `APP_KEY`, configure HTTPS/production `APP_URL`,
`APP_ENV=production`, `APP_DEBUG=false`, Secure cookies and persistent writable
session/cache storage. Do not publicly expose `storage/app/materials`, redact
bearer-token URLs from infrastructure logs, provision a real administrator, and
never seed demo passwords in production. Upgrade existing school data using only
`php artisan migrate --force`, **never** `migrate:fresh` or Pest. Guardian access is
read-only; automatic quiz-score transfer remains outside the release.

## Run locally

Install PHP 8.4 with `pdo_pgsql` and `bcmath`, Composer, and PostgreSQL 16. Create an empty
development database and a separate test database. An existing gradebook
database can be upgraded with the same migrations.

```sh
composer install
cp -n .env.example .env
```

Only when `APP_KEY` is empty in a **new** environment, run
`php artisan key:generate`. Do not rotate an existing application's key or overwrite
its `.env` while preparing a verification database.

Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in
`.env` for the development database. Set `CACHE_STORE=file` and
`SESSION_DRIVER=cookie` (or configure equivalent persistent stores).
Run `php artisan migrate` to apply pending, additive migrations. Never run
`migrate:fresh` on an existing school database. For an empty demo database,
run `php artisan db:seed` once. Back up the database and private materials before
deployment; `storage/app/materials` must be writable and must not be exposed by
the web server or a public storage symlink.

```sh
php artisan serve --host=127.0.0.1 --port=8017
```

Open [the portal](http://127.0.0.1:8017/login). Set `APP_URL` to your local URL
so activation links and invites point to the right address.

| Account | Seeded email (sign-in) | Password |
| --- | --- | --- |
| Admin | `admin@test.com` | `password` |
| Teacher | `teacher@test.com` | `password` |
| Student | `student1@test.com` (also `student2@test.com`, `student3@test.com`; student numbers `S-1001`–`S-1003`) | `password` |

All staff and student accounts sign in with their email address on `/login` (`AuthController::login`); student numbers are school identifiers shown on rosters, report cards, and transcripts rather than login usernames.

Demo credentials are for local use only. Bootstrap a real administrator with
`php artisan admin:create "Admin Name" admin@example.com` (interactive password).
Admins create inactive teacher/student accounts in People and copy the activation
link for delivery. Tokens are hashed, expire in 48 hours, and work once. No email
delivery is claimed. Class invites let existing students join a course after signing in.

## Semester migration and legacy records

`2026_11_23_000001_add_semester_id_to_classes` adds a nullable foreign key without
changing the existing `semester` term label. Backfill uses exact term-name matches,
narrowed by the existing section's semester or school year when available. It
links only a single matching semester; unknown or ambiguous terms remain unlinked.

New school-managed classes select a semester **ID**. A section must have that same
`semester_id`. Old clients posting a term label to the admin endpoint are accepted
only if that name identifies exactly one semester; ambiguous labels are rejected.
For unresolved records, open **Admin → Class setup → Set up → Semester and
section**, select the correct year/semester and a matching section (or No section),
and save. This deliberately updates the readable label and the foreign key;
teacher, enrollments, assessments, and grades are not changed.

## Lessons and quizzes

Open a class's **Lessons & quizzes** workspace from its gradebook page.
Teachers can create/edit lesson text and attach one PDF, TXT, PNG, or JPEG (10 MB
maximum). Files live on the private `materials` disk. Downloads require the current
assigned teacher or an active student enrollment plus a published lesson.
Completion is unique per lesson/student and repeat-safe. Lesson text is escaped,
not rendered as arbitrary HTML. Editing a published lesson keeps it published;
completion records are retained.

Quizzes support 1–100 multiple-choice questions, 2–6 choices per question, one
correct choice, and a duration of 1–180 minutes. The authoring UI starts with four
choices per question and supports adding questions. Every question is one point.
Teachers can edit drafts; publication permanently locks questions and duration.
Create another quiz for revisions. Students have one attempt per quiz; start/resume
never resets its deadline. Save answers explicitly and submit before the deadline.

Deadline checks and score calculation run on the server under an attempt row lock.
At or after the deadline, late payloads are ignored and only previously saved
answers are graded. Expired attempts finalize when the student next opens/saves/
submits, or the teacher reviews/releases them; no background worker is required.
Repeated saves after submission and repeated submissions do not change results.
Student pages receive no answer key, and no score until the teacher releases that
specific submitted attempt. Teacher review shows answers and scores. Release is
idempotent and preserves its original releaser/time. Current class assignments
govern teacher access, even when another teacher originally authored the content.

Retakes and automatic transfer of quiz points into the gradebook remain later
milestones. Quiz result release is separate from quarter publication.

## Quarter gradebooks and semester report cards (Phase 3)

1. Open a teaching class → **Quarter gradebooks**, select its semester's quarter,
   and open it. Classes without a resolved semester must first be corrected by an
   admin. No date/name guessing assigns historical assessments to quarters.
2. Configure General, Quizzes, Projects, and Exams with whole-number percentage
   weights totaling 100. Create assessments, optionally edit their draft title/
   category/maximum, and record scores. A maximum cannot drop below existing scores.
3. Each quarter starts with an active-enrollment roster snapshot. **Sync draft
   roster** explicitly adds new students with blank scores and removes departed
   students from draft quarter assessments, retaining scores for remaining students.
   Publication requires the current active roster to exactly match, a nonempty
   roster/assessment set, and all scores in range. A blank is ungraded; zero counts.
4. Publish the quarter to freeze source scores, weights, policy version, category
   calculation, class/term/student labels, publisher ID, and publication time in an
   append-only JSONB snapshot. Source assessments publish atomically. Quarter items
   cannot be individually published through historical web/API endpoints.
5. Publish the **semester report card** after every configured quarter in that
   semester has a published snapshot with the same student roster. This produces
   one subject/class card per student; it does not publish another teacher's class.
   Inconsistent quarter rosters deliberately block averaging rather than silently
   treating a missing quarter as zero or skipping it. Transfers/excused quarters
   require a future explicit policy; do not edit published history to work around it.

### Calculation policy (version 1)

- Category percentage = total category points earned ÷ total possible × 100.
  Assessment percentages are **not** averaged individually.
- Contribution = earned ÷ possible × category weight. The quarter total is the
  sum of contributions.
- Every positive-weight category needs at least one assessment. Empty zero-weight
  categories contribute zero; there is no automatic weight redistribution.
  Scores for every assessment are required even when its category weight is zero.
- BCMath uses 16 fractional decimal digits for calculation. Quarter grades round
  **half-up to two decimals only after summing** contributions. Category percentage
  and contribution cells round for display, not as inputs to the total.
- Semester grade = equal arithmetic mean of the snapshots' **pre-rounding quarter
  totals**, then half-up to two decimals. Every configured semester quarter counts,
  including inactive quarter definitions; the required set is frozen in the card
  at publication. Example: 40.00 and 80.00 → 60.00. No transmutation is applied.

Score edits (new and historical web/API paths), policy changes, roster sync,
assessment metadata changes, and quarter publication share the lock order
**class → quarter gradebook → assessment**. Published quarter/semester records
reject SQL UPDATE/DELETE via PostgreSQL triggers. Publication is idempotent; a
repeat returns the same snapshot and original publisher/time. There is no
correction/revision workflow in this milestone. Back up before deployment.

Students see only their own published snapshot entry. Published roster membership
preserves their own report history after enrollment ends; drafts and other students'
results remain inaccessible. Teacher access always follows current assignment.
The **Historical gradebook** keeps old unassigned assessments, original scores,
and original point-total calculations separate from new weighted reports.

## Verify

Point testing at a dedicated PostgreSQL database. In `.env.testing`, configure
the test database connection and an application key. The feature suite uses
`RefreshDatabase`, which can reset the database it connects to.

```sh
php vendor/bin/pest --colors=never
php artisan route:list
find app routes database config tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

Phase 2 checkpoint: **48 tests, 385 assertions**, including all 35 Phase 1 tests. Coverage
includes semester backfill ambiguity, mismatched sections, private downloads,
hidden drafts, reassignment, attempt ownership, invalid answers, deadlines,
duplicate submissions, and score release.

Chrome automation is in `tests/browser/phase-two.cjs`. Use an **empty isolated
database**, migrate/seed it, and start a separate app instance. The script creates
`P2-BIO`, assigns the demo teacher/student, publishes a lesson and two-question quiz,
completes/submits, confirms the score is hidden, releases it, and verifies 2/2.
It also checks the private download and mobile overflow. It requires installed
Google Chrome and the browser test dependency from the setup below.

```sh
export PATH="/opt/homebrew/bin:$PATH"
createdb -O gradebook gradebook_phase2_verify
DB_DATABASE=gradebook_phase2_verify php artisan migrate --seed --force
DB_DATABASE=gradebook_phase2_verify APP_URL=http://127.0.0.1:8026 \
  php artisan serve --host=127.0.0.1 --port=8026
# In another terminal:
GRADEBOOK_URL=http://127.0.0.1:8026 \
  NODE_PATH=.browser-tests/node_modules \
  node tests/browser/phase-two.cjs
```

Use another empty database/name for a rerun rather than resetting school data.
Screenshots are written to `storage/app/verification/phase-two/`.
Verified Chrome workflow: passed, no console/page/HTTP errors. An additive upgrade
on a separate copy of the Phase 1 database also preserved hashes of accounts,
legacy class fields, enrollments, and grades. The original development database
was not migrated or reset during Phase 2 verification.

See [architecture](docs/ARCHITECTURE.md) for access rules and grade publication.

### Phase 3 verification

**66 tests / 508 assertions**, including the unchanged 48-test baseline. PHP lint,
Blade compilation, Composer validation and route listing pass (**104 routes**).
New tests cover quarter/semester boundaries, metadata edits, roster changes,
missing/zero scores, weighted point ratios, rounding, draft visibility, own-report
access, reassignment, repeat publication, SQL snapshot immutability, and actual
lock contention from independent PostgreSQL connections during edit/publication.

Fresh install and browser verification use `gradebook_phase3_verify`. Upgrade
verification uses a copy of the real Phase 2 schema/data in
`gradebook_phase3_upgrade`, including completed lessons and a released quiz attempt.
Fingerprints match before/after for users, classes, enrollments, assessments,
grades, lessons, completions, quizzes, and attempts (excluding only the added
nullable assessment FK). Original development/Phase 2 databases were not reset or
migrated. New migration: `2026_11_24_000001_create_quarter_gradebooks.php`.

Exact verification commands (from the project directory; create new isolated DB
names if these already exist; `migrate:fresh` is for this verification DB **only**):

```sh
export PATH="/opt/homebrew/bin:$PATH"
createdb -O gradebook gradebook_phase3_verify
DB_DATABASE=gradebook_phase3_verify php artisan migrate:fresh --seed --force
php vendor/bin/pest --colors=never
find app routes database config tests -name '*.php' -print0 | xargs -0 -n1 php -l
php artisan route:list
php artisan view:cache
php artisan view:clear
composer validate --no-check-publish

# Start the isolated preview, leaving ordinary development data untouched:
CACHE_PREFIX=phase3_verify_isolated DB_DATABASE=gradebook_phase3_verify \
  APP_URL=http://127.0.0.1:8036 \
  php artisan serve --host=127.0.0.1 --port=8036
# Another terminal, with system Chrome and the HR project's Playwright installed:
GRADEBOOK_URL=http://127.0.0.1:8036 \
  NODE_PATH=.browser-tests/node_modules \
  node tests/browser/phase-three.cjs

# Upgrade a COPY, never the original Phase 2 DB:
createdb -O gradebook gradebook_phase3_upgrade
pg_dump --no-owner --no-privileges gradebook_phase2_verify | \
  psql -h 127.0.0.1 -U gradebook \
  -d gradebook_phase3_upgrade -q -v ON_ERROR_STOP=1
psql -d gradebook_phase3_upgrade -At -f tests/phase-three-fingerprints.sql > before.txt
DB_DATABASE=gradebook_phase3_upgrade php artisan migrate --force
psql -d gradebook_phase3_upgrade -At -f tests/phase-three-fingerprints.sql > after.txt
diff -u before.txt after.txt
```

Supply local PostgreSQL credentials through `PGPASSWORD` or `.pgpass`; never
commit them. The actual fingerprint logs were saved in the approved OpenCode
temporary directory, not in school data. Chrome passed: Q1 40/60 weighting with a
zero score → Q1 40.00% → Q2
80.00% → published semester 60.00% → student sees only their own breakdown and card.
No console/page/HTTP errors; mobile report fits. Screenshots:
`storage/app/verification/phase-three/`. No blockers were found at the Phase 3
checkpoint. Guardian access is implemented below; automatic quiz-score transfer
remains deferred.

## Guardian access (Phase 4)

1. **Admin → Guardians**: verify the guardian/student relationship against school
   records, then create a guardian profile with one or more students. Contact email
   identifies the guardian profile; it does not create a staff/student account.
2. Open the profile to add/restore or revoke individual student relationships.
   Choose **Issue / renew access link**, with an access duration of **1–90 days**
   (default 30). Copy the one-time link from the immediate response and deliver it
   securely yourself. No email is sent. The raw link is not put in a database or
   flash session, and cannot be recovered later; only its SHA-256 hash is stored.
3. The guardian opens the landing page and presses **Open guardian portal**.
   GET requests do not consume the link, avoiding accidental use by link scanners.
   The CSRF-protected POST consumes it atomically and creates a separate session.
   Used, expired, revoked, or superseded links cannot be redeemed again.
4. The guardian selects an actively linked student and views that student's
   **published semester cards only**, including the preserved grading breakdown.
   Classmates' entries in the same publication are never rendered. Drafts,
   quarter-only results, lessons, quizzes, and mutation actions are not exposed.
5. **Revoke guardian access** blocks both unused links and every already-open
   guardian session on the next request. **Renew** also invalidates all old links
   and sessions, then issues a fresh grant. Revoking just one student link blocks
   that student's direct report URLs while leaving other active links available.

Guardian profiles, relationships, and sessions live in additive `guardians`,
`guardian_student_links`, and `guardian_sessions` tables; no existing user roles or
published records change. Sessions use a random bearer in a separate Laravel-
encrypted, HttpOnly, SameSite=Lax cookie named `school_gradebook_guardian`, scoped
to `/guardian`. Only a hash is stored server-side. The cookie never signs the
guardian into Laravel's staff/student guard. Guardian logout closes only that
guardian session, not an independent staff/student login.

Every protected guardian request rechecks grant version, expiry and revocation;
every student/report request additionally rechecks the active relationship and
that student's presence in the immutable semester snapshot. The session cannot
outlive its grant, including when an old browser cookie is replayed. Guardian
pages and link-issuance responses are private/no-store with no-referrer headers.
Renew after signing out if a new guardian session is needed. Already-viewed or
downloaded information cannot be remotely erased; revocation blocks subsequent
server access. Back/forward-cache restores reload before reusing report pages.

Production must use HTTPS (`SESSION_SECURE_COOKIE=true`), `APP_DEBUG=false`, and
appropriate trusted-proxy settings. Redact guardian access-token URLs from proxy/
web-server/analytics logs, do not add third-party tracking to these pages, and
treat the copied link as a credential. The application deliberately never emails
or logs generated raw tokens itself. Restrict database/backups and admin access.

### Phase 4 verification

**79 tests / 642 assertions**, including all 66 baseline tests. PHP lint passes
for **92 files**; **116 routes**, Blade compilation and Composer validation pass.
New coverage includes admin-only provisioning, one-use/hash-only links, expired/
revoked/renewed grants, existing-session revocation, individual relationship
revocation, multiple linked students, direct URLs, missing/tampered cookies,
unpublished and quarter-only visibility, own-entry projection, read-only access,
and separation from staff/student authentication.

`gradebook_phase4_fresh` verifies an empty install. `gradebook_phase4_verify` is
an upgraded **copy** of the Phase 3 verification DB, with published cards. Existing
account/class/enrollment/assessment/grade/learning/quiz/quarter/publication
fingerprints match before/after the upgrade. Original databases were untouched.

Exact commands from the project directory (use new isolated DB names if occupied):

```sh
export PATH="/opt/homebrew/bin:$PATH"
createdb -O gradebook gradebook_phase4_fresh
DB_DATABASE=gradebook_phase4_fresh php artisan migrate --seed --force

# COPY the verified Phase 3 DB, including published report cards:
createdb -O gradebook gradebook_phase4_verify
pg_dump --no-owner --no-privileges gradebook_phase3_verify | \
  psql -h 127.0.0.1 -U gradebook \
  -d gradebook_phase4_verify -q -v ON_ERROR_STOP=1
psql -d gradebook_phase4_verify -At -f tests/phase-four-fingerprints.sql > before.txt
DB_DATABASE=gradebook_phase4_verify php artisan migrate --force
psql -d gradebook_phase4_verify -At -f tests/phase-four-fingerprints.sql > after.txt
diff -u before.txt after.txt

php vendor/bin/pest --colors=never
find app routes database config tests -name '*.php' -print0 | xargs -0 -n1 php -l
php artisan route:list
php artisan view:cache
php artisan view:clear
composer validate --no-check-publish

CACHE_PREFIX=phase4_verify_isolated DB_DATABASE=gradebook_phase4_verify \
  APP_URL=http://127.0.0.1:8046 \
  php artisan serve --host=127.0.0.1 --port=8046
# Another terminal (Chrome and @playwright/test required):
GRADEBOOK_URL=http://127.0.0.1:8046 \
  NODE_PATH=.browser-tests/node_modules \
  node tests/browser/phase-four.cjs
```

The local verification password is not a production credential. Actual fingerprint
and test logs are in the approved OpenCode temporary directory. The Chrome script
uses independent admin/guardian contexts and creates a new uniquely emailed
guardian each run. It links Student One and Student Three, copies/redeems the link,
checks Student One's published **60.00%** card with no classmate data, verifies the
other student has no published card, checks **390px mobile layout**, and revokes
access from the admin context. The existing guardian session then receives **403**
on the same direct report URL and portal home. No unexpected console/page/HTTP
errors; those revocation 403s are expected. Screenshots:
`storage/app/verification/phase-four/`. No blockers found. Quiz-score transfer is
still outside this milestone.

## Phase 4 roster workflow verification

**113 Pest tests / 1033 assertions passed** (including all prior baselines). New
test suites:
- `tests/Feature/RosterImportTest.php`: **9 tests / 82 assertions**
- `tests/Feature/EnrollmentWorkflowTest.php`: **5 tests / 67 assertions**
- `tests/Feature/PublishedGradeCorrectionTest.php`: **6 tests / 94 assertions**

Fresh install/browser DB: `gradebook_workflow_verify`. A separate upgraded copy of
the release database retains matching before/after fingerprints for accounts,
classes, enrollments, assessments, grades, and publication records. The original
development and release demo databases were not migrated or reset.

Exact verification commands (native PHP 8.4 / PostgreSQL 16; create new isolated DB
names if occupied):

```sh
export PATH="/opt/homebrew/bin:$PATH"
php vendor/bin/pest --colors=never
find app routes database config tests -name '*.php' -print0 | xargs -0 -n1 php -l
php artisan route:list
php artisan view:cache
php artisan view:clear

createdb -O gradebook gradebook_workflow_verify
DB_DATABASE=gradebook_workflow_verify php artisan migrate --seed --force
APP_ENV=local DB_DATABASE=gradebook_workflow_verify \
  APP_URL=http://127.0.0.1:8067 CACHE_STORE=file \
  CACHE_PREFIX=workflow_verify SESSION_DRIVER=file \
  php artisan serve --host=127.0.0.1 --port=8067
# Another terminal, from school-gradebook (system Chrome required):
GRADEBOOK_URL=http://127.0.0.1:8067 \
  NODE_PATH=.browser-tests/node_modules \
  node tests/browser/roster-workflows.cjs
```

The Pest command uses the dedicated `gradebook_test` DB from `phpunit.xml`.
`APP_KEY` and database credentials come from the local, git-ignored `.env.testing`
file or the environment, not from committed test configuration. Chrome uses
separate admin/teacher/student/guardian cookie contexts; all four talk to the
same `gradebook_workflow_verify` database.

Upgrade preservation commands (COPY only; supply local PostgreSQL credentials via
`PGPASSWORD` or `.pgpass`, never commit them):

```sh
createdb -O gradebook gradebook_workflow_upgrade
pg_dump --no-owner --no-privileges gradebook_workflow_verify | \
  psql -h 127.0.0.1 -U gradebook \
  -d gradebook_workflow_upgrade -q -v ON_ERROR_STOP=1
psql -d gradebook_workflow_upgrade -At -f tests/roster-workflow-fingerprints.sql > before.txt
DB_DATABASE=gradebook_workflow_upgrade php artisan migrate --force
psql -d gradebook_workflow_upgrade -At -f tests/roster-workflow-fingerprints.sql > after.txt
diff -u before.txt after.txt
```

Fingerprint comparison excludes only the newly added import staging columns; all
old values and publication records must match. Actual logs are in the approved
OpenCode temporary directory. **No blockers found.**

Mobile and keyboard accessibility verified: 390px viewport passes with no horizontal
overflow; Tab/Enter skip-link navigates the admin page; correction and roster pages
are usable with keyboard only.

Evidence: **11 screenshots** and `result.json` in
`storage/app/verification/roster-workflows/`. The JSON records pass/fail, Chrome
version, steps and expected denials, without activation/access tokens. CLI logs and
before/after development checks are in the approved OpenCode temporary directory.
**No acceptance blockers found.**

Demo sign-in details (isolated DB run):

| Account | Sign-in email / access | Password / access |
| --- | --- | --- |
| Admin | `admin@test.com` | `password` |
| Teacher | `teacher@test.com` | `password` |
| Student | `student1@test.com`, `student2@test.com`, `student3@test.com` (`S-1001`–`S-1003`) | `password` |
| Guardian | Admin → Guardians → Create → Issue / renew access link | One-time link from admin response |

The guardian's one-time link is consumed and its session is deliberately revoked at the
end of acceptance. Renew it in the admin portal to try the guardian demo; do not
expect the old URL to work. All these credentials and fixture data are **local demos
only**, never production.

### Browser walkthrough results

- **Keyboard**: first Tab reaches the skip link and Enter moves focus to main content
- **Roster import**: dry-run preview shows two valid rows and writes nothing; confirmation provisions the new account and shows its one-time activation link once
- **Publish**: teacher publishes a scored quarter and its semester card
- **Correction**: admin corrects a published score by keyboard; revision history shows the delta and reason; published semester card reflects the corrected quarter in the same transaction
- **Student/Guardian**: student and linked guardian see the corrected quarter and semester result without the staff-only reason
- **Transfer**: transfer preview is read-only; confirmation moves only current membership, history stays; student's published result survives transfer and term rollover
- **Rollover**: rollover preview lists active students; confirmation completes source rows without copying grades; destination class has active enrolments and no copied published results

### Workflow / status matrix

| Feature | State | Notes |
|---------|-------|-------|
| Roster import (CSV → dry-run → confirm → activate) | ✅ complete | 2000-row / 2 MB limits; parse errors persisted; all-or-nothing confirmation; admin-scoped; batch-level staging |
| Transfer (current → new class) | ✅ complete | Preview first; source enrollment retained; published history preserved |
| Term rollover (active → completed) | ✅ complete | Source status becomes `completed`; published grades stay on source |
| Published grade corrections | ✅ complete | Append-only revisions; original snapshots untouched; reasons staff-only; semester card updated in same transaction |
| Student/guardian visibility of corrections | ✅ complete | Corrected date/revision shown; reason hidden from students/guardians |
| Mobile (390px) layout | ✅ complete | No horizontal overflow on roster, class, correction pages |
| Keyboard navigation (skip link) | ✅ complete | Tab→skip link→Enter→main content |
| Published reports (admin visibility) | ✅ complete | Admin can view quarter/semester reports; teachers must be currently assigned; students/guardians scoped |

### Backup / restore commands

- **Backup workflow copy**: `pg_dump --no-owner --no-privileges gradebook_workflow_verify > backup.sql`
- **Restore from backup**: `psql -h 127.0.0.1 -U gradebook -d gradebook_workflow_verify -f backup.sql`
- **Never** run `migrate:fresh` / `db:seed` against a non-verification database.
- Always use a new isolated DB name (e.g. `gradebook_workflow_verify_2`, etc.).

### Open decisions / known limitations

- Correction `reason` is stored in the database but not shown to students/guardians; only corrected date/revision note is visible. Open policy: should reasons ever be visible? No decision changed.
- `enrollment_status` blank = no change for existing; default `active` only for new. Edge case: reimporting a file that previously had blank status rows—behavior depends on whether the enrollment already exists with active status.
- No external integrations (OneRoster, certifications, third-party SIS). All data lives in the `gradebook` PostgreSQL schema.

### Production container behind HTTPS

Use a separate deployment environment and a protected Compose env file. Set
`APP_KEY` (retain the existing key on upgrades), `DB_PASSWORD`,
`GRADEBOOK_PUBLIC_URL` (the external HTTPS URL), and
`GRADEBOOK_TRUSTED_PROXY` (the exact IP Apache sees as its reverse-proxy peer).
The host reverse proxy must overwrite the forwarded protocol and preserve the
public Host header. Publish only the reverse proxy. The app port binds to
loopback and PostgreSQL has no host port.

```sh
docker compose --env-file .env.production -f docker-compose.yml \
  -f docker-compose.production.yml up -d --build --wait
docker compose --env-file .env.production -f docker-compose.yml \
  -f docker-compose.production.yml exec -T --user www-data app php artisan migrate --force
```

The override uses Apache with the Laravel public directory as its document root.
Provision the initial admin with `php artisan admin:create`. Back up both the
PostgreSQL and application storage volumes and test a restore on a separate
instance. Check sign-in over HTTPS, secure cookies, and a protected lesson
download before opening access to the school.

### Render Free portfolio setup

In the Render Docker web service, leave the root directory blank and use `Dockerfile.production`, set `PORT=8000`,
set the health check to `/up`, and use `sh docker/render-start.sh` as the Docker
command. Supply a private `APP_KEY` and the Render Postgres internal URL as
`DB_URL`. The startup script runs migrations against that database.

To create the first admin without shell access, set `GRADEBOOK_ADMIN_EMAIL` and
a private `GRADEBOOK_ADMIN_PASSWORD` (16 to 72 bytes) in Render before the first
deploy. Sign in and remove both bootstrap variables after confirming the account
works. Repeated starts preserve an existing admin's credentials. Use only
synthetic data on the Free instance because its local files are ephemeral and its
database expires after 30 days.

## Academic Analytics, Attendance, Verified Transcripts & REST API

- **Configurable Grading Scales & Weighted GPA:** `grading_scales` + `classes.credit_hours` + `App\Actions\AcademicStanding` provide exact BCMath letter-grade mapping, 4.0 GPA point conversion, and credit-weighted term/cumulative GPA (with built-in A/B/C/D/F defaults when unseeded). PostgreSQL GIN indexes optimize JSONB publication lookups.
- **Attendance Management:** Teachers record daily class attendance (`present`, `absent`, `late`, `excused`) under class locks; students review their own attendance history; guardians see a read-only attendance overview for actively linked students.
- **Explainable At-Risk Early-Warning Engine:** `App\Actions\DetectAtRiskStudents` evaluates grade thresholds, declining quarter-over-quarter trends, missing assessments, unsubmitted quizzes, attendance rate, and unexcused absences to surface deterministic `low` / `medium` / `high` risk alerts with human-readable reasons on teacher and admin dashboards.
- **Printable Official Transcripts & Cryptographic Verification:** `App\Actions\BuildStudentTranscript` compiles multi-subject semester transcripts (including latest append-only correction overlays) with `@media print` styling and a deterministic HMAC-SHA256 verification code publicly verifiable at `/verify/{code}` without leaking sensitive PII.
- **Versioned Sanctum REST API (`/api/v1/*`):** Bearer-token API (`POST /api/v1/tokens`, `DELETE /api/v1/tokens/current`, `GET /api/v1/me`, `GET /api/v1/classes`, `GET /api/v1/classes/{classroom}/attendance`, `GET /api/v1/classes/{classroom}/at-risk`, `GET /api/v1/transcripts/{semester}`) alongside all legacy routes, with zero Closure routes so `php artisan route:cache` succeeds in CI and production.
