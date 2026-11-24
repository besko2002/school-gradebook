<?php

namespace Tests\Feature;

use App\Actions\{GuardianAccess, QuarterGradebooks};
use App\Models\{Classroom, Enrollment, Guardian, GuardianSession, GuardianStudentLink, Quarter, SchoolYear, Semester, SemesterPublication, User};
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GuardianAccessTest extends TestCase
{
    private function fixture(): array
    {
        $teacher = $this->signInAsTeacher();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create(['name' => 'Linked Learner']);
        $other = User::factory()->student()->create(['name' => 'Private Classmate']);
        $year = SchoolYear::create(['name' => 'Guardian year']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Guardian semester']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);
        $classroom = Classroom::factory()->create(['name' => 'Published subject', 'teacher_id' => $teacher->id, 'semester_id' => $semester->id]);
        foreach ([$student, $other] as $user) Enrollment::create(['class_id' => $classroom->id, 'student_id' => $user->id, 'status' => 'active']);
        $action = app(QuarterGradebooks::class);
        $book = $action->open($classroom, $quarter);
        $assessment = $action->assessment($book, ['title' => 'Published assessment', 'category' => 'general', 'max_score' => 100]);
        $assessment->grades()->where('student_id', $student->id)->update(['score' => 75]);
        $assessment->grades()->where('student_id', $other->id)->update(['score' => 91]);
        $action->publish($book);
        $report = $action->semester($classroom);
        $guardian = Guardian::create(['name' => 'Verified Guardian', 'email' => 'guardian@example.test']);
        GuardianStudentLink::create(['guardian_id' => $guardian->id, 'student_id' => $student->id, 'linked_by' => $admin->id]);
        return compact('teacher', 'admin', 'student', 'other', 'classroom', 'book', 'report', 'guardian');
    }

    private function open(Guardian $guardian, User $admin): string
    {
        $token = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        [$raw] = app(GuardianAccess::class)->redeem($token);
        $this->withCookie(GuardianAccess::COOKIE, $raw);
        return $raw;
    }

    #[Test]
    public function only_admins_can_create_guardians_link_students_issue_or_revoke_access(): void
    {
        extract($this->fixture());
        $data = ['name' => 'New Guardian', 'email' => 'new@example.test', 'student_ids' => [$student->id, $other->id]];
        $this->actingAs($teacher)->get(route('admin.guardians.index'))->assertForbidden();
        $this->post(route('admin.guardians.store'), $data)->assertForbidden();
        $this->actingAs($student)->post(route('admin.guardians.issue', $guardian), ['days' => 7])->assertForbidden();
        $this->post(route('admin.guardians.revoke', $guardian))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.guardians.index'))->assertOk();
        $this->post(route('admin.guardians.store'), $data)->assertRedirect();
        $new = Guardian::where('email', 'new@example.test')->firstOrFail();
        $this->assertCount(2, $new->links);
        $this->get(route('admin.guardians.show', $new))->assertOk()->assertSee('Issue or renew access');
        $this->post(route('admin.guardians.link', $new), ['student_id' => $teacher->id])->assertSessionHasErrors('student_id');
    }

    #[Test]
    public function admin_receives_copyable_link_without_persisting_raw_token_in_database_or_session(): void
    {
        extract($this->fixture());
        $response = $this->actingAs($admin)->post(route('admin.guardians.issue', $guardian), ['days' => 7])
            ->assertOk()->assertSee('Copy this one-time link now')->assertSee('No email has been sent.');
        $url = $response->viewData('accessUrl');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $guardian->fresh()->access_token_hash);
        $this->assertNotSame($token, $guardian->fresh()->access_token_hash);
        $this->assertArrayNotHasKey('access_token_hash', $guardian->fresh()->toArray());
        $this->assertStringNotContainsString($token, json_encode(session()->all()));
        $response->assertHeader('Cache-Control', 'max-age=0, no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
    }

    #[Test]
    public function link_exchange_is_single_use_and_creates_only_a_separate_secure_guardian_session(): void
    {
        extract($this->fixture());
        $token = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        auth()->logout();
        $this->get(route('guardian.access', $token))->assertOk()->assertSee('Open guardian access')->assertDontSee('Linked Learner');
        $this->get(route('guardian.access', $token))->assertOk(); // Link scanners do not consume it.
        $response = $this->post(route('guardian.redeem', $token))->assertRedirect(route('guardian.index'));
        $cookie = $response->getCookie(GuardianAccess::COOKIE);
        $raw = $cookie->getValue();
        $this->assertSame('/guardian', $cookie->getPath());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame(hash('sha256', $raw), GuardianSession::firstOrFail()->session_hash);
        $this->assertNull($guardian->fresh()->access_token_hash);
        $this->assertNotNull($guardian->fresh()->redeemed_at);
        $this->assertGuest();
        $this->get(route('guardian.access', $token))->assertNotFound();
        $this->post(route('guardian.redeem', $token))->assertNotFound();
        $this->assertDatabaseCount('guardian_sessions', 1);
        $this->withCookie(GuardianAccess::COOKIE, $raw)->get(route('guardian.index'))->assertOk()->assertSee('Linked Learner');
        $this->assertGuest();
    }

    #[Test]
    public function expired_and_revoked_unused_links_are_rejected(): void
    {
        extract($this->fixture());
        $token = app(GuardianAccess::class)->issue($guardian, 1, $admin->id);
        $this->travel(1)->days();
        $this->get(route('guardian.access', $token))->assertNotFound()->assertDontSee('Published subject');
        $this->post(route('guardian.redeem', $token))->assertNotFound();
        $this->travelBack();
        $next = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        app(GuardianAccess::class)->revoke($guardian);
        $this->get(route('guardian.access', $next))->assertNotFound();
        $this->post(route('guardian.redeem', $next))->assertNotFound();
        $this->assertDatabaseCount('guardian_sessions', 0);
    }

    #[Test]
    public function guardian_sees_only_linked_students_own_published_semester_entries(): void
    {
        extract($this->fixture());
        $this->open($guardian, $admin);
        $this->get(route('guardian.index'))->assertOk()->assertSee('Linked Learner')->assertSee('Published subject')->assertDontSee('Private Classmate');
        $this->get(route('guardian.report', [$student, $report]))->assertOk()
            ->assertSee('Linked Learner · Semester grade: 75.00%')->assertDontSee('Private Classmate')->assertDontSee('91.00%')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get(route('guardian.report', [$other, $report]))->assertForbidden();
        $this->get(route('guardian.index', ['student_id' => $other->id]))->assertForbidden();
    }

    #[Test]
    public function multiple_student_selector_and_direct_urls_obey_current_relationships(): void
    {
        extract($this->fixture());
        $this->actingAs($admin)->post(route('admin.guardians.link', $guardian), ['student_id' => $other->id])->assertRedirect();
        $this->post(route('admin.guardians.link', $guardian), ['student_id' => $other->id])->assertRedirect();
        $this->assertDatabaseCount('guardian_student_links', 2);
        $this->open($guardian, $admin);
        $this->get(route('guardian.index', ['student_id' => $other->id]))->assertOk()->assertSee('Private Classmate · Published semester cards');
        $this->get(route('guardian.report', [$other, $report]))->assertOk()->assertSee('Private Classmate · Semester grade: 91.00%')->assertDontSee('Linked Learner · Semester grade:');
        $link = $guardian->links()->where('student_id', $other->id)->firstOrFail();
        $this->post(route('admin.guardians.unlink', [$guardian, $link]))->assertRedirect();
        $this->get(route('guardian.report', [$other, $report]))->assertForbidden();
        $this->get(route('guardian.report', [$student, $report]))->assertOk();
        $this->post(route('admin.guardians.link', $guardian), ['student_id' => $other->id])->assertRedirect();
        $this->get(route('guardian.report', [$other, $report]))->assertOk();
    }

    #[Test]
    public function revocation_blocks_an_already_signed_in_guardian_on_every_report_request(): void
    {
        extract($this->fixture());
        $raw = $this->open($guardian, $admin);
        $this->get(route('guardian.report', [$student, $report]))->assertOk();
        $this->actingAs($admin)->post(route('admin.guardians.revoke', $guardian))->assertRedirect();
        $this->withCookie(GuardianAccess::COOKIE, $raw)->get(route('guardian.report', [$student, $report]))
            ->assertForbidden()->assertSee('Guardian access unavailable')->assertDontSee('Published subject')->assertDontSee('75.00%');
        $this->get(route('guardian.index'))->assertForbidden();
    }

    #[Test]
    public function renewal_invalidates_old_links_and_existing_sessions(): void
    {
        extract($this->fixture());
        $oldToken = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        $replacement = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        $this->get(route('guardian.access', $oldToken))->assertNotFound();
        [$raw] = app(GuardianAccess::class)->redeem($replacement);
        $this->withCookie(GuardianAccess::COOKIE, $raw)->get(route('guardian.index'))->assertOk();
        $new = app(GuardianAccess::class)->issue($guardian, 14, $admin->id);
        $this->get(route('guardian.report', [$student, $report]))->assertForbidden();
        $this->get(route('guardian.access', $new))->assertOk();
        $this->post(route('guardian.redeem', $new))->assertRedirect();
        $this->assertDatabaseCount('guardian_sessions', 2);
    }

    #[Test]
    public function expiry_and_tampered_or_missing_session_cookies_block_report_access(): void
    {
        extract($this->fixture());
        $this->get(route('guardian.index'))->assertForbidden();
        $this->withCookie(GuardianAccess::COOKIE, str_repeat('x', 64))->get(route('guardian.report', [$student, $report]))->assertForbidden();
        $raw = $this->open($guardian, $admin);
        $this->get(route('guardian.report', [$student, $report]))->assertOk();
        $this->travel(7)->days();
        $this->withCookie(GuardianAccess::COOKIE, $raw)->get(route('guardian.report', [$student, $report]))->assertForbidden();
        $this->get(route('guardian.index'))->assertForbidden();
    }

    #[Test]
    public function no_unpublished_cards_quarter_only_results_or_quizzes_are_visible_to_guardians(): void
    {
        extract($this->fixture());
        $unpublishedStudent = User::factory()->student()->create(['name' => 'Unpublished Learner']);
        GuardianStudentLink::create(['guardian_id' => $guardian->id, 'student_id' => $unpublishedStudent->id, 'linked_by' => $admin->id]);
        $this->open($guardian, $admin);
        auth()->logout();
        $this->get(route('guardian.index', ['student_id' => $unpublishedStudent->id]))->assertOk()
            ->assertSee('No published semester report cards for this student.')->assertDontSee('Published subject');
        $this->get(route('guardian.report', [$unpublishedStudent, $report]))->assertNotFound();
        $this->actingAs($teacher);
        $quarterOnlyClass = Classroom::factory()->create(['name' => 'Quarter-only subject', 'teacher_id' => $teacher->id, 'semester_id' => $classroom->semester_id]);
        Enrollment::create(['class_id' => $quarterOnlyClass->id, 'student_id' => $student->id, 'status' => 'active']);
        $quarterOnly = app(QuarterGradebooks::class)->open($quarterOnlyClass, $book->quarter);
        $item = app(QuarterGradebooks::class)->assessment($quarterOnly, ['title' => 'Quarter only item', 'category' => 'general', 'max_score' => 100]);
        $item->grades()->update(['score' => 88]);
        app(QuarterGradebooks::class)->publish($quarterOnly);
        auth()->logout();
        $this->get(route('guardian.index', ['student_id' => $student->id]))->assertOk()->assertSee('Published subject')->assertDontSee('Quarter-only subject');
        $this->get(route('guardian.report', [$student->id, 999999]))->assertNotFound();
        $this->get(route('quarters.report', $book->publication))->assertRedirect(route('login'));
        $this->get(route('semester.report', $report))->assertRedirect(route('login'));
        $this->get(route('learning.index', $classroom))->assertRedirect(route('login'));
    }

    #[Test]
    public function guardian_session_never_authenticates_staff_or_student_routes_and_is_read_only(): void
    {
        extract($this->fixture());
        $this->open($guardian, $admin);
        auth()->logout();
        $this->get(route('admin.guardians.index'))->assertRedirect(route('login'));
        $this->post(route('admin.guardians.link', $guardian), ['student_id' => $other->id])->assertRedirect(route('login'));
        $this->post(route('semester.publish', $classroom))->assertRedirect(route('login'));
        $this->post(route('guardian.report', [$student, $report]))->assertStatus(405);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->assertGuest();
        $this->assertDatabaseCount('semester_publications', 1);
    }

    #[Test]
    public function guardian_exchange_and_logout_leave_a_separate_staff_session_unchanged(): void
    {
        extract($this->fixture());
        $this->actingAs($admin);
        $token = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        $response = $this->post(route('guardian.redeem', $token))->assertRedirect();
        $raw = $response->getCookie(GuardianAccess::COOKIE)->getValue();
        $this->assertAuthenticatedAs($admin);
        $this->withCookie(GuardianAccess::COOKIE, $raw)->post(route('guardian.logout'))->assertOk()->assertSee('Guardian session signed out');
        $this->assertAuthenticatedAs($admin);
        $this->get(route('guardian.index'))->assertForbidden();
        $this->assertDatabaseCount('guardian_sessions', 0);
    }

    #[Test]
    public function issuance_requires_active_student_links_and_bounded_expiry(): void
    {
        extract($this->fixture());
        $this->actingAs($admin)->post(route('admin.guardians.issue', $guardian), ['days' => 0])->assertSessionHasErrors('days');
        $this->post(route('admin.guardians.issue', $guardian), ['days' => 91])->assertSessionHasErrors('days');
        $link = $guardian->links()->firstOrFail();
        $this->post(route('admin.guardians.unlink', [$guardian, $link]))->assertRedirect();
        $this->post(route('admin.guardians.issue', $guardian), ['days' => 7])->assertStatus(422);
        $this->assertNull($guardian->fresh()->access_token_hash);
        $otherGuardian = Guardian::create(['name' => 'Different Guardian', 'email' => 'different@example.test']);
        $this->post(route('admin.guardians.unlink', [$otherGuardian, $link]))->assertNotFound();
    }
}
