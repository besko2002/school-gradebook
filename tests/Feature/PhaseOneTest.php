<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseOneTest extends TestCase
{
    private function tokenFromActivationUrl(string $url): string
    {
        return basename((string) parse_url($url, PHP_URL_PATH));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function admin_provisions_a_teacher_with_a_hashed_single_use_activation_link(): void
    {
        $this->signInAsAdmin();

        $response = $this->post(route('admin.teachers.store'), [
            'name' => 'Ada Teacher',
            'email' => 'ada@example.test',
        ]);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('No email has been sent');
        $activationUrl = (string) $response->viewData('activationUrl');
        $this->assertNotSame('', $activationUrl);

        $teacher = User::where('email', 'ada@example.test')->firstOrFail();
        $token = $this->tokenFromActivationUrl($activationUrl);
        $this->assertStringNotContainsString($token, json_encode(session()->all()));

        $this->assertFalse($teacher->is_active);
        $this->assertNull($teacher->activated_at);
        $this->assertSame(hash('sha256', $token), $teacher->activation_token_hash);
        $this->assertNotSame($token, $teacher->activation_token_hash);
        $this->assertTrue($teacher->activation_expires_at->isFuture());

        auth()->logout();

        $this->get(route('activate.show', $token))
            ->assertOk()
            ->assertSee('Activate your account')
            ->assertSee('Ada Teacher');

        $this->post(route('activate.submit', $token), [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($teacher->fresh());

        $teacher->refresh();
        $this->assertTrue($teacher->is_active);
        $this->assertNull($teacher->activation_token_hash);
        $this->assertNull($teacher->activation_expires_at);
        $this->assertNotNull($teacher->activated_at);
        $this->assertTrue(Hash::check('new-password-123', $teacher->password_hash));

        // The link is single-use.
        auth()->logout();
        $this->get(route('activate.show', $token))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->post(route('activate.submit', $token), [
            'password' => 'another-password-123',
            'password_confirmation' => 'another-password-123',
        ])->assertStatus(422);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function expired_activation_links_are_rejected_without_activating_the_account(): void
    {
        $student = User::factory()->student()->create([
            'student_number' => 'S-EXPIRED',
            'is_active' => false,
        ]);

        $token = 'expired-activation-token';
        $student->forceFill([
            'activation_token_hash' => hash('sha256', $token),
            'activation_expires_at' => now()->subHour(),
        ])->save();

        $this->get(route('activate.show', $token))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->post(route('activate.submit', $token), [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertStatus(422);

        $student->refresh();
        $this->assertFalse($student->is_active);
        $this->assertSame(hash('sha256', $token), $student->activation_token_hash);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function regenerating_an_activation_link_invalidates_the_previous_link(): void
    {
        $this->signInAsAdmin();

        $created = $this->post(route('admin.teachers.store'), [
            'name' => 'Grace Teacher',
            'email' => 'grace@example.test',
        ]);
        $created->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $teacher = User::where('email', 'grace@example.test')->firstOrFail();
        $firstToken = $this->tokenFromActivationUrl((string) $created->viewData('activationUrl'));
        $this->assertStringNotContainsString($firstToken, json_encode(session()->all()));

        $regenerated = $this->from(route('admin.teachers'))
            ->post(route('admin.users.activation-link', $teacher));
        $regenerated->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $secondToken = $this->tokenFromActivationUrl((string) $regenerated->viewData('activationUrl'));
        $this->assertStringNotContainsString($secondToken, json_encode(session()->all()));
        $this->assertNotSame($firstToken, $secondToken);

        $teacher->refresh();
        $this->assertSame(hash('sha256', $secondToken), $teacher->activation_token_hash);

        $this->get(route('activate.show', $firstToken))->assertRedirect(route('login'));
        $this->get(route('activate.show', $secondToken))->assertOk();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function admin_routes_reject_teachers_students_and_guests(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($teacher)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.teachers'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.classes.index'))->assertForbidden();

        $this->actingAs($teacher)->post(route('admin.teachers.store'), [
            'name' => 'Should Not Exist',
            'email' => 'blocked@example.test',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.test']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.teachers'))->assertOk();
        $this->actingAs($admin)->get(route('admin.students'))->assertOk();
        $this->actingAs($admin)->get(route('admin.classes.index'))->assertOk();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function admin_can_set_up_a_term_section_class_and_assignments(): void
    {
        $this->signInAsAdmin();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create(['student_number' => 'S-2001']);

        $this->post(route('admin.school-years.store'), [
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ])->assertRedirect(route('admin.school-years.index'));
        $schoolYear = SchoolYear::where('name', '2026-2027')->firstOrFail();

        $this->post(route('admin.semesters.store'), [
            'school_year_id' => $schoolYear->id,
            'name' => 'Fall 2026',
            'start_date' => '2026-09-01',
            'end_date' => '2026-12-20',
        ])->assertRedirect(route('admin.semesters.index'));
        $semester = Semester::where('name', 'Fall 2026')->firstOrFail();

        $this->post(route('admin.quarters.store'), [
            'semester_id' => $semester->id,
            'name' => 'Q1',
            'start_date' => '2026-09-01',
            'end_date' => '2026-10-31',
        ])->assertRedirect(route('admin.quarters.index'));
        $quarter = Quarter::where('name', 'Q1')->firstOrFail();

        $this->post(route('admin.sections.store'), [
            'name' => 'Grade 7 - A',
            'program_level' => 'Grade 7',
            'school_year_id' => $schoolYear->id,
            'semester_id' => $semester->id,
            'quarter_id' => $quarter->id,
        ])->assertRedirect(route('admin.sections.index'));
        $section = Section::where('name', 'Grade 7 - A')->firstOrFail();

        $this->post(route('admin.classes.store'), [
            'name' => 'Algebra I',
            'code' => 'MATH-101',
            'semester' => 'Fall 2026',
            'section_id' => $section->id,
        ]);
        $classroom = Classroom::where('code', 'MATH-101')->firstOrFail();
        $this->assertSame($section->id, $classroom->section_id);

        $this->post(route('admin.classes.assign-teacher', $classroom), [
            'teacher_id' => $teacher->id,
        ])->assertRedirect();
        $this->post(route('admin.classes.enroll-student', $classroom), [
            'student_id' => $student->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('classes', [
            'id' => $classroom->id,
            'teacher_id' => $teacher->id,
            'section_id' => $section->id,
        ]);
        $this->assertDatabaseHas('enrollments', [
            'class_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        $this->get(route('admin.classes.show', $classroom))
            ->assertOk()
            ->assertSee('Algebra I')
            ->assertSee('Grade 7 - A')
            ->assertSee($teacher->name)
            ->assertSee($student->name);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_reassignment_moves_web_and_api_rights_and_preserves_metadata(): void
    {
        $teacherA = User::factory()->teacher()->create();
        $teacherB = User::factory()->teacher()->create();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        $classroom = Classroom::factory()->create(['teacher_id' => $teacherA->id]);
        Enrollment::create([
            'class_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        $this->actingAs($teacherA);
        $assessmentOne = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Web Path Assessment',
            'max_score' => 100,
        ])->assertStatus(201)->json('id');
        $assessmentTwo = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'API Path Assessment',
            'max_score' => 100,
        ])->assertStatus(201)->json('id');

        foreach ([$assessmentOne, $assessmentTwo] as $assessmentId) {
            $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
                'grades' => [['student_id' => $student->id, 'score' => 80]],
            ])->assertOk();
        }

        $this->actingAs($admin);
        $this->post(route('admin.classes.assign-teacher', $classroom), [
            'teacher_id' => $teacherB->id,
        ])->assertRedirect();
        $this->assertSame($teacherB->id, $classroom->fresh()->teacher_id);

        // Previous teacher loses every management path.
        $this->actingAs($teacherA);
        $this->get(route('teacher.classes.show', $classroom))->assertForbidden();
        $this->post(route('teacher.assessments.scores', $assessmentOne), [
            'grades' => [['student_id' => $student->id, 'score' => 99]],
        ])->assertForbidden();
        $this->post(route('teacher.assessments.publish', $assessmentOne))->assertForbidden();
        $this->getJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentTwo}")->assertForbidden();
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentTwo}/scores", [
            'grades' => [['student_id' => $student->id, 'score' => 99]],
        ])->assertForbidden();
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentTwo}/publish")->assertForbidden();

        // Newly assigned teacher can view, grade, and publish through both paths.
        $this->actingAs($teacherB);
        $this->get(route('teacher.classes.show', $classroom))
            ->assertOk()
            ->assertSee('Web Path Assessment');
        $this->post(route('teacher.assessments.scores', $assessmentOne), [
            'grades' => [['student_id' => $student->id, 'score' => 85]],
        ])->assertRedirect();
        $this->post(route('teacher.assessments.publish', $assessmentOne))->assertRedirect();
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentTwo}/scores", [
            'grades' => [['student_id' => $student->id, 'score' => 90]],
        ])->assertOk();
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentTwo}/publish")->assertOk();

        $webAssessment = Assessment::findOrFail($assessmentOne);
        $apiAssessment = Assessment::findOrFail($assessmentTwo);

        // Author metadata stays with the original teacher; publisher is the new teacher.
        $this->assertSame($teacherA->id, $webAssessment->teacher_id);
        $this->assertSame($teacherA->id, $apiAssessment->teacher_id);
        $this->assertSame($teacherB->id, $webAssessment->published_by);
        $this->assertSame($teacherB->id, $apiAssessment->published_by);

        // Republishing after another reassignment keeps the original publisher metadata.
        $this->actingAs($admin);
        $this->post(route('admin.classes.assign-teacher', $classroom), [
            'teacher_id' => $teacherA->id,
        ])->assertRedirect();
        $publishedAt = $webAssessment->published_at;

        $this->actingAs($teacherA);
        $this->post(route('teacher.assessments.publish', $assessmentOne))->assertRedirect();

        $webAssessment->refresh();
        $this->assertSame($teacherB->id, $webAssessment->published_by);
        $this->assertTrue($publishedAt->equalTo($webAssessment->published_at));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function students_see_only_their_own_published_grades_from_enrolled_classes(): void
    {
        $teacher = User::factory()->teacher()->create();
        $otherTeacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create(['student_number' => 'S-3001']);
        $classmate = User::factory()->student()->create(['student_number' => 'S-3002']);

        $visibleClass = Classroom::factory()->create([
            'name' => 'Visible Class',
            'teacher_id' => $teacher->id,
        ]);
        $hiddenClass = Classroom::factory()->create([
            'name' => 'Hidden Class',
            'teacher_id' => $otherTeacher->id,
        ]);

        Enrollment::create(['class_id' => $visibleClass->id, 'student_id' => $student->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $visibleClass->id, 'student_id' => $classmate->id, 'status' => 'active']);

        $published = Assessment::factory()->create([
            'class_id' => $visibleClass->id,
            'teacher_id' => $teacher->id,
            'title' => 'Published Quiz',
            'max_score' => 100,
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $teacher->id,
        ]);
        Grade::create(['assessment_id' => $published->id, 'student_id' => $student->id, 'score' => 85]);
        Grade::create(['assessment_id' => $published->id, 'student_id' => $classmate->id, 'score' => 70]);

        $draft = Assessment::factory()->create([
            'class_id' => $visibleClass->id,
            'teacher_id' => $teacher->id,
            'title' => 'Draft Project',
            'max_score' => 100,
            'status' => 'draft',
        ]);
        Grade::create(['assessment_id' => $draft->id, 'student_id' => $student->id, 'score' => 50]);

        // A stale grade row in a class the student is not enrolled in must stay hidden.
        $hidden = Assessment::factory()->create([
            'class_id' => $hiddenClass->id,
            'teacher_id' => $otherTeacher->id,
            'title' => 'Hidden Exam',
            'max_score' => 100,
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $otherTeacher->id,
        ]);
        Grade::create(['assessment_id' => $hidden->id, 'student_id' => $student->id, 'score' => 99]);

        $this->actingAs($student);

        $this->get(route('student.results'))
            ->assertOk()
            ->assertSee('Visible Class')
            ->assertDontSee('Hidden Class')
            ->assertDontSee('Published Quiz')
            ->assertDontSee('id="invite-token"', false);

        $this->get(route('student.results', ['view' => 'grades']))
            ->assertOk()
            ->assertDontSee('id="invite-token"', false)
            ->assertSee('Published Quiz')
            ->assertDontSee('Draft Project')
            ->assertDontSee('Hidden Exam')
            ->assertSee('85 / 100');

        $this->get(route('student.classes.show', $visibleClass))
            ->assertOk()
            ->assertSee('Published Quiz')
            ->assertSee('85 / 100')
            ->assertDontSee('70 / 100')
            ->assertDontSee('Draft Project');

        $this->get(route('student.classes.show', $hiddenClass))->assertForbidden();

        $results = $this->getJson('/api/students/results')->assertOk()->json('grades');
        $this->assertCount(1, $results);
        $this->assertSame('Published Quiz', $results[0]['title']);
        $this->assertSame(85, $results[0]['score']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function sign_in_has_one_form_and_old_links_redirect_to_it(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Email')->assertDontSee('Email or student number')
            ->assertDontSee('Choose your portal');
        foreach (['student', 'teacher', 'admin'] as $role) {
            $this->get(route("login.{$role}"))->assertRedirect(route('login'));
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function student_signs_in_with_email_and_student_number_is_rejected(): void
    {
        $student = User::factory()->student()->create(['student_number' => 'S-4001']);

        $this->post(route('login.post'), [
            'identifier' => 'S-4001',
            'password' => 'password',
        ])->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $this->post(route('login.post'), [
            'identifier' => $student->email,
            'password' => 'password',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($student);
        $this->get('/')->assertRedirect(route('student.results'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function portal_links_send_guests_to_sign_in_and_enforce_roles(): void
    {
        $studentPortal = route('student.results', ['view' => 'join']);
        $teacherPortal = route('teacher.dashboard', ['view' => 'drafts']);

        $this->get($studentPortal)->assertRedirect(route('login'));
        $this->get($teacherPortal)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->teacher()->create())->get($studentPortal)->assertForbidden();
        $this->actingAs(User::factory()->student()->create())->get($teacherPortal)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function staff_sign_in_with_email_and_the_account_determines_access(): void
    {
        $teacher = User::factory()->teacher()->create();
        $this->post(route('login.post'), [
            'identifier' => $teacher->email,
            'password' => 'password',
            'role' => 'admin',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($teacher);
        $this->get('/')->assertRedirect(route('teacher.dashboard'));
        $this->get(route('admin.dashboard'))->assertForbidden();
        auth()->logout();

        $admin = User::factory()->admin()->create();
        $this->post(route('login.post'), [
            'identifier' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
        $this->get('/')->assertRedirect(route('admin.dashboard'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function shared_sign_in_rejects_wrong_passwords_and_inactive_accounts(): void
    {
        $teacher = User::factory()->teacher()->create();
        $this->post(route('login.post'), [
            'identifier' => $teacher->email,
            'password' => 'incorrect-password',
        ])->assertSessionHas('error');
        $this->assertGuest();

        $inactive = User::factory()->student()->create([
            'student_number' => 'S-4002',
            'is_active' => false,
        ]);
        $this->post(route('login.post'), [
            'identifier' => $inactive->email,
            'password' => 'password',
        ])->assertSessionHas('error');
        $this->assertGuest();
        $this->assertFalse($inactive->fresh()->is_active);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function gradebook_pages_are_private_and_inactive_accounts_lose_existing_access(): void
    {
        $teacher = $this->signInAsTeacher();
        $this->get(route('teacher.dashboard'))->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Frame-Options', 'DENY');

        $teacher->update(['is_active' => false]);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->assertGuest();

        $this->actingAs($teacher);
        $this->get(route('teacher.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function provisioned_student_can_activate_then_sign_in_with_email(): void
    {
        $this->signInAsAdmin();

        $created = $this->post(route('admin.students.store'), [
            'name' => 'New Student',
            'email' => 'new-student@example.test',
            'student_number' => 'S-5001',
        ]);
        $created->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $student = User::where('email', 'new-student@example.test')->firstOrFail();
        $token = $this->tokenFromActivationUrl((string) $created->viewData('activationUrl'));
        $this->assertStringNotContainsString($token, json_encode(session()->all()));

        $this->assertFalse($student->is_active);
        $this->assertSame(hash('sha256', $token), $student->activation_token_hash);

        auth()->logout();

        $this->post(route('activate.submit', $token), [
            'password' => 'student-password-123',
            'password_confirmation' => 'student-password-123',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($student->fresh());

        auth()->logout();

        $this->post(route('login.post'), [
            'identifier' => $student->email,
            'password' => 'student-password-123',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($student->fresh());
    }
}
