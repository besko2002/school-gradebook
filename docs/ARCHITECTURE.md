# School Gradebook architecture

School Gradebook is a Laravel monolith with a Blade front end and PostgreSQL for
accounts and coursework. The browser and application share an origin. Laravel
handles authentication, session cookies, CSRF protection, and route dispatch.

## Roles and course access

| Action | Teacher | Student |
| --- | --- | --- |
| Create courses | Own courses | — |
| Issue or revoke invites | Own courses | — |
| Join a course | — | Own enrollment, using a valid invite |
| View the roster and drafts | Own courses | — |
| Save scores and publish | Current assigned classes (original author retained) | — |
| View published grades | Own course gradebook | Own scores in enrolled courses |

Administrators provision inactive teacher and student accounts and share hashed,
single-use, 48-hour activation links rendered directly in private/no-store views
(never flashed into session storage). All staff and student accounts sign in with
email on `/login`; student numbers are school identifiers shown on rosters,
report cards, and transcripts. Legacy registration/invites remain for compatibility.
Existing account records are retained. No mail delivery is claimed.

## Data and enrollment

A course is stored in the existing `classes` table. A course belongs to a teacher
and links to students through `enrollments`. The database keeps one enrollment
per course and student. Invitations belong to a course and record the issuer,
expiry, and revocation. Laravel stores the hash of the invite token. The raw
token is displayed in the invitation link when the teacher creates it.

## Assessments and publication

Creating an assessment snapshots the active roster as grade rows. A new
enrollment applies to future assessments. Scores remain editable in the draft
state. Zero is a valid score and a null score indicates an ungraded row.

Score saves and publication acquire the same assessment row lock within a
PostgreSQL transaction. Each operation checks the assessment state under the
lock. Publishing requires a nonempty roster with all scores entered and stores
the publication time and publisher together. Published scores are immutable.

Student queries are scoped to the signed-in student and published assessments.
The course pages show individual results, and the teacher gradebook shows the
assessment roster and grading progress.

## Assessment categories and course totals

Assessments are grouped into General, Quizzes, Projects, and Exams. Existing
assessments start in General. The course total divides the student's published
points earned by the published points possible. Category totals use the same
calculation scope. Draft assessments and ungraded rows stay out of student totals.
The teacher gradebook can filter drafts with scores still missing.

## Phase 2: semester identity

`classes.semester_id` is a nullable FK to `semesters`; `academicSemester()` is the
relation (the old `semester` attribute remains a readable compatibility label).
The additive backfill only links exact, unambiguous term matches, narrowing by
section semester/year if known. Unknown and ambiguous labels are untouched.
School-managed creation uses IDs and requires a section from that semester.
Admin class setup explicitly resolves legacy terms and can clear/change sections.
Old admin clients may use a uniquely identifiable label; legacy teacher course
creation can still retain an unresolved text term. No IDs or grades are rewritten.

## Phase 2: content and private materials

`lessons` contains class ID, original creator, title, escaped plain-text body,
publication time, and an optional file path/name. `lesson_completions` has a unique
lesson/student key. Completion is repeat-safe and requires active enrollment and
publication. Published lessons remain editable; prior completion is retained.
There is no separate lecture model in this milestone.

Materials use a dedicated private local disk at `storage/app/materials`, outside
public storage and Laravel's generic local serving route. Only the authorized
lesson download controller serves files, with attachment disposition, nosniff,
and private/no-store headers. Allowed uploads: PDF/TXT/PNG/JPEG, 10 MB maximum.
Replacing a file removes the old one after the DB save succeeds.

## Phase 2: quizzes and attempts

`quizzes` stores class/creator, duration, publication time, and an ordered JSONB
array of questions, choices, and correct-choice indexes. Questions are not exposed
by model serialization. Student question projections include only prompt/choices.
Published quizzes are immutable, preserving grading inputs for every attempt.
One question earns one point; retakes and weighted questions are deferred.

`quiz_attempts` is unique on quiz/student and stores start/deadline, saved answer
indexes, submission time, calculated score, and result-release actor/time. Starts
lock the quiz row; saves/submissions lock the attempt row. Timely saves merge
validated answer indexes. The server rejects unknown questions/invalid choices.
At the deadline, only previously persisted answers count, and late payloads are
ignored. Repeated submissions return the original result. Expiry is lazily
finalized by student or teacher access, not by a worker. Timestamps include an
explicit offset so PostgreSQL's session timezone cannot shorten a timer.

Teacher mutations lock and recheck the current class assignment. Reassignment
revokes old-teacher access while retaining creator/release metadata. Students need
active enrollment and own-attempt identity on every attempt request. Model score
serialization is hidden; the student view renders a score only after `released_at`.
Teacher release locks the same attempt, requires submission, and is idempotent.
Existing assessment gradebook publication is separate and unchanged.

## Verification status

48 tests / 385 assertions on isolated PostgreSQL (`gradebook_test`), including all
35 existing tests. Fresh migration/seed and Chrome use `gradebook_phase2_verify`;
an additive upgrade of a Phase 1 DB copy uses `gradebook_phase2_upgrade`. Account,
legacy class, enrollment and grade hashes match before/after the upgrade.
Chrome verifies assignment/enrollment → lesson/quiz publication → completion/
submission → hidden score → teacher release → visible score, including private
download and mobile overflow. No browser console/page/HTTP errors.
That Phase 2 checkpoint deferred weighting/report cards. Phase 3 now implements
them below. Guardian access is implemented in Phase 4 below; automated
quiz-to-gradebook import remains deferred.

## Phase 3: quarter gradebooks and historical separation

The additive migration `2026_11_24_000001_create_quarter_gradebooks` adds:

- `quarter_gradebooks`: unique class/quarter, category weights and roster IDs.
- Nullable `assessments.quarter_gradebook_id`. Existing assessments remain NULL;
  neither dates nor legacy term labels reliably identify their quarter. Historical
  web views retain the original published point totals without mixing quarter items.
- `quarter_publications`: one immutable full snapshot per quarter gradebook.
- `semester_publications`: one immutable subject/class card per class/semester.

Each quarter must belong to `classes.semester_id`. A teacher opens a draft book
from the class workspace. Its initial roster is active enrollment; explicit sync
adds blank score rows and removes departed students from **draft quarter items**,
retaining remaining students' scores. Quarter publication requires a nonempty
unchanged active roster and assessments whose grade rows exactly match it.
Missing/out-of-range scores block publication; zero is graded. Teachers may edit
draft assessment title/category/maximum but cannot lower a maximum below a saved
score. Legacy records, prior published grades, lessons and quiz attempts are not
reassigned or rewritten by migration.

## Phase 3: weighting and rounding policy v1

Weights are whole-number percentages in the four existing categories and must
total 100. Category earned/possible points aggregate across assessments; do not
average assessment percentages. Contribution is earned / possible * weight.
Positive-weight categories require assessment points; empty zero-weight categories
contribute zero. No automatic renormalization or implicit excused rule exists.
Every assessment score is required, including zero-weight items.

BCMath (now an explicit Composer platform requirement) calculates to 16 fractional
digits. The quarter grade is the sum of contributions rounded half-up to 2 decimals
only at the end. Display percentages/contributions use separate 2-decimal rounding.
The snapshot retains pre-rounding totals and all source scores/maximums, weights,
category earned/possible/percent/contribution, policy version, student/class/term
labels, publisher ID and publication time. Published views use snapshots, not
current names, weights, enrollments or recalculated live grades.

## Phase 3: publication and locking

All quarter mutations lock **class → quarter_gradebook → assessment** in that order.
The class lock serializes teacher reassignment and same-class quarter/semester
operations. `LockAssessment` applies the same strategy to historical web/API score
routes when they receive a quarter item, preventing bypass. Standalone historical
items retain their assessment-row-lock behavior. Individual publication of a draft
quarter item is blocked: publish its whole quarter instead.

Quarter publication validates current assignment, semester, complete policy,
roster and scores under these locks, creates a snapshot, and marks the items
published in the same transaction. Repeated publication returns the existing
snapshot before inspecting mutable current configuration. Scores, metadata,
weights and roster edits are then rejected. PostgreSQL triggers reject UPDATE and
DELETE on both publication tables; JSON snapshots are hidden from generic model
serialization. Corrections/revisions are not yet supported; never overwrite history.

## Phase 3: semester report cards and student access

Semester cards are subject/class-specific: a teacher can publish only their
currently assigned class, not a school-wide card spanning other teachers' classes.
Publication requires every configured quarter of the class semester (including
inactive definitions) to have a quarter snapshot with the exact same student IDs.
Different rosters or missing quarters block averaging rather than silently losing
work or imputing zeros. Transfer/excused grading policies are deferred.

The semester grade is the equal mean of **pre-rounding** quarter totals, then
half-up to 2 decimals. No transmutation is applied. The immutable card copies the
source quarter publication IDs, displayed grades, pre-rounding totals, category
breakdowns, policy and publication metadata. The required quarter set is captured
at publication; later quarter/calendar changes do not rewrite an existing card.

Student report endpoints project **only the authenticated student's snapshot entry**;
no controller serializes an entire class publication to a student. Presence in the
published roster permits own historical report access after enrollment ends.
Teacher views require current class assignment, even for an old publisher. No
quarter draft or unpublished semester card has a student-facing endpoint. Gradebook
snapshots are independent of released learning-quiz attempts; no automatic transfer
is added in Phase 3. The guardian portal is implemented in Phase 4 below.

## Phase 3 verification

- Native PHP 8.4.28 + BCMath; PostgreSQL 16.16. All **66 tests / 508 assertions**
  pass, including the original 48. PHP lint, Blade compilation, Composer validation
  and **104 routes** pass.
- New coverage: wrong-semester quarters, unresolved legacy terms, score/metadata
  edits, invalid weights, missing/zero scores, category totals/rounding, roster
  mismatch, immutable snapshots, repeated publication, historical grades,
  reassignment, draft visibility, own-report privacy and semester averaging.
- Independent PostgreSQL connections attempt `FOR UPDATE NOWAIT` while actual
  HTTP score-save/publication actions hold their quarter locks. Both directions
  block; publication sees committed edits and late web/API edits cannot alter it.
- Fresh install/browser DB: `gradebook_phase3_verify`. Upgrade DB:
  `gradebook_phase3_upgrade`, restored from the Phase 2 verification DB. All original
  accounts, classes, enrollments, assessments, grades, lessons/completions and
  quizzes/attempts retain before/after fingerprints. Only the new nullable FK is
  excluded from assessment comparison. Original DBs remain untouched.
- `tests/browser/phase-three.cjs`: teacher selects Q1, sets 40/60 weights, saves zero
  and other scores, publishes Q1 (40.00%), Q2 (80.00%) and semester card (60.00%).
  Student sees only their published result/calculation; desktop/mobile fit with no
  console/page/HTTP errors. Screenshots: `storage/app/verification/phase-three/`.
- Exact run/upgrade/fingerprint commands are in README. No blockers found.

## Phase 4: guardian identity and relationships

Guardians are separate profiles, **not** new users or Laravel staff/student roles.
The additive migration `2026_11_25_000001_create_guardian_access_tables` adds:

- `guardians`: name/contact email, nullable unique SHA-256 access-token hash,
  monotonically increasing access version, grant expiry, redemption/revocation
  timestamps and issuing admin ID.
- `guardian_student_links`: unique guardian/student relationship, linking admin,
  timestamps and revocation time. Relationship removal is a soft revocation, with
  explicit admin restoration supported. Student IDs must belong to student users.
- `guardian_sessions`: unique session-bearer hash, guardian ID, grant version,
  absolute expiry and creation time. It stores neither report data nor a raw token.

Admins verify relationships through school procedures before provisioning. They
can link multiple students, issue/renew 1–90 day access, revoke a relationship, or
revoke an entire guardian grant. Mutations lock the guardian row; issuance checks
for at least one active relationship. Existing accounts, classes, grades,
publications, lessons and quizzes are not rewritten or backfilled.

## Phase 4: single-use link and independent session

Issuance generates a cryptographically random 64-character token, stores only its
SHA-256 hash, and renders the copyable link directly in a private/no-store admin
response. It is **not persisted in a flash session** and no mail delivery is claimed.
Renewal increments the grant version, invalidating all old links and sessions.

`GET /guardian/access/{token}` is a non-consuming landing page with no student or
report information. Its CSRF-protected, throttled POST locks the guardian row,
rechecks expiry/revocation/use, clears the hash, records redemption and creates a
new random session bearer. Duplicate redemption cannot create another session.
The bearer is stored only in a separate Laravel-encrypted HttpOnly SameSite=Lax
cookie (`school_gradebook_guardian`, path `/guardian`); the DB stores its hash.
HTTPS deployments use Secure cookies. Cookie lifetime is capped by the grant,
and server expiry is checked even if an old cookie is replayed.

This never calls `auth()->login()` or shares guardian permissions with the web
guard. A guardian cookie alone cannot authenticate admin, teacher, student or API
routes. A staff user opening guardian access in the same browser retains an
independent staff login; guardian logout deletes only the guardian session and
cookie. After logout the school must issue a new single-use link for re-entry.

## Phase 4: every-request authorization and read-only reports

The guardian middleware resolves the cookie hash and freshly loads its guardian
on **every protected request**. It requires a matching access version, active
unexpired grant, unexpired session, and no revocation. Revoking the guardian
increments the version and clears any unused token: already-open sessions fail
on their very next report/home request, independently of browser cookie expiry.

The student selector is built from active relationships, never arbitrary request
IDs. Both selector requests and direct report URLs recheck an active relationship
to the requested student (whose role must still be student). The report endpoint
then verifies that student's entry exists in a `semester_publications` snapshot.
It projects exactly **one** student result into the shared semester-card partial;
other students' results in the same snapshot are not rendered or serialized.

Guardians may read linked students' published historical semester cards even when
school enrollment later ends, but not after the guardian/student relationship is
revoked. A different selected student never implicitly authorizes a direct URL.
No drafts, quarter-only results, live scores, learning materials, quiz attempts or
mutation endpoints are exposed. The sole guardian POST after redemption is logout.
Staff/student report views retain their existing authorization and use the same
presentation partial, not the guardian session.

Guardian pages and issued-link responses use private/no-store, no-referrer,
noindex/nofollow and frame-denial headers. Back/forward-cache restores reload to
revalidate. Revocation cannot erase information already viewed or copied; it
prevents subsequent server access. Production requires HTTPS, Secure cookies,
`APP_DEBUG=false`, and access-token URL redaction at proxy/web-server/analytics
layers. Generated raw tokens are not written to application logs by these actions.

## Phase 4 verification

- **79 tests / 642 assertions**, including all 66 baseline tests. Coverage includes
  admin-only actions, hashed single-use tokens, expiry/revocation/renewal,
  existing-session invalidation, unlink/restore, multi-student selection, direct
  URL privacy, unpublished/quarter-only visibility, cookie tampering and isolation
  from web/API authentication. Prior publication/concurrency tests still pass.
- Fresh install: isolated `gradebook_phase4_fresh`. Upgrade/browser:
  `gradebook_phase4_verify`, restored from a copy of Phase 3 with published cards.
  `tests/phase-four-fingerprints.sql` proves all preexisting records and immutable
  quarter/semester publications unchanged before/after migration.
- PHP lint: 92 files. Routes: 116. Blade compilation and Composer validation pass.
- `tests/browser/phase-four.cjs`: independent Chrome admin/guardian contexts;
  admin links two students/copies link → guardian redeems/sees the correct 60.00%
  semester card without classmates' data → linked student without a published card
  sees an empty state → 390px mobile fits → admin revokes → existing guardian
  session receives 403 on its original direct report URL and portal home.
  No unexpected console/page/HTTP errors (revocation 403s expected).
- Screenshots: `storage/app/verification/phase-four/`. Exact fresh/upgrade/test/
  browser commands are in README. No blockers found. Automatic quiz-score transfer
  remains explicitly outside this milestone.

## Explicit quiz-to-quarter transfer (post-release addition)

Quiz release still does not automatically affect the gradebook. A teacher-only
GET preview / CSRF-protected POST import flow lets the current class teacher
choose an already-open draft quarter in the quiz's class and semester.
Preview takes short-lived gradebook locks for consistent reads, but writes nothing;
confirmation repeats every check and row decision against current server data.

An additive unique nullable `assessments.source_quiz_id` links one quiz to one
assessment across all quarters. First import creates it only when at least one
current roster row is eligible; later imports reuse it. Category is always Quizzes
and maximum equals question count. Title may change, but maximum/category cannot
drift, and a quiz cannot be retargeted to a second quarter. Published quizzes
remain immutable.

Import follows class → quarter gradebook → assessment → source attempt row locks.
This serializes duplicate imports and manual edits/publication with the existing
quarter strategy. Only submitted, released, non-null scores for assessment-roster
students can fill untouched blanks; zero is eligible. Missing/unreleased attempts
stay ungraded and attempts outside that roster are reported as skipped. Import
never silently changes the roster, weights, publication state or report snapshots.

The eligibility decision is repeated under those locks when confirmation arrives.
If no row is eligible, including when a preview has gone stale, import is a no-op:
it creates no assessment, leaves the quiz unlinked, writes no grades, and returns
every row's skip reason. A later release can still create the link and import.

Grades retain imported attempt ID, import actor/time and a manual-edit timestamp.
Existing scores and previously imported rows are never overwritten. Manual score
changes, including clearing an imported score, survive retries. Quarter score
forms mark actual changes, not unchanged blanks submitted alongside another row;
legacy web/API score-entry paths also mark manual writes. A teacher must explicitly
enter a score to change a protected manual value; no force-reimport option exists.

The manual-edit marker is added by this migration. A score intentionally cleared
before the upgrade has no marker, so it may look like an untouched blank and be
filled by the first import. Review draft quarters before importing. To protect a
cleared row, enter a valid score and save, then clear it and save again; saving an
already blank row does not record the marker.

The response shows imported/skipped rows and reasons directly rather than putting
large rosters into cookie-backed flash sessions. Both preview and confirmation
reject published quarters. Existing immutable quarter/semester publication JSON
and historical assessment/grade values are not rewritten by migration.

Verification: 92 Pest tests / 762 assertions, retaining all 79 baseline tests;
96 PHP files lint, 118 routes and Blade compilation pass. Coverage includes a
zero-eligible import that creates no assessment or quiz link, followed by a later
release that imports successfully, plus stale-preview rechecks. An independent
PostgreSQL connection confirms lock contention during actual HTTP import. A release
DB copy upgrade retains existing value and publication fingerprints. Chrome verifies
released 1/2 → non-writing preview → import → duplicate no-op → draft score →
quarter publication → student's own 50.00% breakdown. No browser errors; mobile
fits. See README for commands and `storage/app/verification/quiz-transfer/` for
evidence. No blockers found; unattended/automatic transfer remains disabled.

## Production Hardening, Indexing, and Academic Modules

### Lock-Order, Validation, Token Handling & Route Caching
- **Class Lock Ordering:** `Admin\ClassroomController::assignTeacher`, `assignSemester`, and `enrollStudent` execute inside `DB::transaction` and acquire `Classroom::whereKey(...)->lockForUpdate()->firstOrFail()` first, matching the `class → quarter_gradebook → assessment` lock hierarchy.
- **Re-enrollment Reactivation:** Enrolling a previously dropped/completed student via admin enrollment or student class invite reactivates the existing `Enrollment` row (`status = 'active'`) rather than silently leaving it inactive via `firstOrCreate`.
- **Invite Ownership:** Invite revocation (`TeacherClassroomController::revokeInvite`) checks current classroom ownership (`$classroom->teacher_id === $request->user()->id`) under the class lock rather than original invite issuer.
- **Referential Integrity & Composite Uniqueness:** `Admin\SemesterController`, `Admin\QuarterController`, and `Admin\SectionController` enforce `(school_year_id, name)` and `(semester_id, name)` uniqueness, validate parent-child term relationships, and reject reparenting a quarter's `semester_id` once `quarter_gradebooks` exist.
- **One-Time Token Rendering:** Account activation links (`Admin\AccountController`) and class invite links (`TeacherClassroomController::storeInvite`) render directly in `Cache-Control: private, no-store, max-age=0` views instead of flashing raw bearer tokens into session cookies.
- **Zero Closure Routes:** All web and API routes use dedicated controllers (`DashboardController`, `TeacherClassroomController`, `StudentClassroomController`, `AuthController`, `Api\AuthController`, etc.), enabling `php artisan route:cache` in CI and production.

### PostgreSQL JSONB Indexing, Configurable Grading Scales & GPA Engine
- Migration `2026_11_29_000001_add_publication_gin_indexes_and_grading_scales` adds PostgreSQL `GIN` indexes on `quarter_publications(snapshot)` and `semester_publications(snapshot)`, adds `credit_hours` (`decimal(5,2)`, default `1.00`) to `classes`, and introduces `grading_scales`.
- `App\Actions\AcademicStanding` (and convenience helpers on `App\Support\PublishedResults`) maps percentages to letter grades and 4.0 GPA points using exact BCMath arithmetic (16-digit intermediate precision, half-up to 2 decimals) and computes multi-course credit-weighted term and cumulative GPA. When `grading_scales` is unseeded, it falls back deterministically to the built-in A/B/C/D/F 4.0 bands.

### Attendance Management Module
- Migration `2026_11_29_000002_create_attendance_tables` creates `attendance_sessions` (unique `(class_id, session_date)`) and `attendance_records` (unique `(attendance_session_id, student_id)`, statuses `present`, `absent`, `late`, `excused`).
- `AttendanceController` authorizes teacher bulk marking against `ClassroomPolicy::update` under a class row lock and ensures only active roster students can be recorded. Students view only their own records; guardians view a read-only single-student attendance summary on `GuardianPortalController::index`.
- `App\Support\AttendanceSummary` computes BCMath attendance rates as `(present + late) / (present + late + absent) * 100` (excluding `excused` sessions from the denominator unless all sessions are excused).

### Explainable At-Risk Student Early-Warning Engine
- `App\Actions\DetectAtRiskStudents` deterministically scores every actively enrolled student (`0–100`) into `low` (`<25`), `medium` (`25–49`), or `high` (`>=50`) risk with human-readable `reasons: string[]` based on:
  1. Current published or draft grade percentage and declining quarter-over-quarter trend,
  2. Missing assessment scores and unsubmitted published quizzes,
  3. Attendance rate and unexcused absences (`AttendanceRecord`).
- Surfaced on the Teacher dashboard, Teacher course workspace, Admin dashboard, and `/api/v1/classes/{classroom}/at-risk`.

### Multi-Subject Official Transcripts & Cryptographic Verification
- Migration `2026_11_29_000003_create_transcript_verifications_table` stores deterministic HMAC-SHA256 verification proofs (`code`, `digest`, safe non-PII `metadata`).
- `App\Actions\BuildStudentTranscript` aggregates all published `SemesterPublication` records for a student in a semester/school year with latest append-only correction overlays (`PublishedResults::semesterSnapshot`), computes credit-weighted GPA, letter grades, and attendance summary, and generates a deterministic `TR-<16-HEX>` code bound to immutable publication IDs + latest revision IDs.
- Printable views (`@media print` in `public/portal.css`) are available to students (`GET /my-transcripts/{semester}`) and linked guardians (`GET /guardian/students/{student}/transcripts/{semester}`).
- Public read-only verification (`GET /verify/{code}`, HTML and JSON) returns verification status, student initials, masked student number, term, credit totals, GPA, standing, and SHA-256 hash proof without exposing email, full name, or classmate data.

### Versioned Sanctum REST API (`/api/v1/*`)
- `User` uses `Laravel\Sanctum\HasApiTokens` backed by `personal_access_tokens` (`2026_11_29_000004_create_personal_access_tokens_table`).
- `POST /api/v1/tokens` exchanges verified active email/password credentials for a Sanctum Bearer token; `DELETE /api/v1/tokens/current` revokes it.
- Protected endpoints (`auth:sanctum` + `EnsureActiveApiUser`) expose `/api/v1/me`, `/api/v1/classes`, `/api/v1/classes/{classroom}/attendance`, `/api/v1/classes/{classroom}/at-risk`, and `/api/v1/transcripts/{semester}` with strict role and class-ownership scoping, while legacy `/api/*` endpoints remain intact.
