<?php

namespace Tests\Feature;

use App\Models\ClassInvite;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Tests\TestCase;

class EnrollmentTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\Test]
    public function students_cannot_create_their_own_accounts(): void
    {
        $this->get('/register')->assertRedirect(route('login'));
        $this->get(route('login'))->assertDontSee('Create a student account');
        $this->post('/register', [
            'name' => 'New User', 'email' => 'new@example.test', 'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertMethodNotAllowed();

        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function legacy_email_submission_still_recognizes_the_account_role(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'legacy-admin@example.test']);

        $this->from(route('login'))
            ->post(route('login.post'), ['email' => 'legacy-admin@example.test', 'password' => 'password'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function class_invites_require_a_school_provisioned_student(): void
    {
        $teacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $token = 'one-time-class-token';
        $invite = ClassInvite::create([
            'class_id' => $classroom->id, 'teacher_id' => $teacher->id,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ]);

        $url = route('student.invites.show', $token);
        $this->get('/register?invite='.$token)->assertRedirect($url);
        $this->get($url)->assertRedirect(route('login'));
        $this->assertNull($invite->fresh()->accepted_at);

        $student = $this->signInAsStudent();
        $this->get($url)->assertRedirect(route('student.results', ['view' => 'join', 'invite' => $token]));
        $this->post(route('student.classes.join'), ['invite_token' => $url])
            ->assertRedirect(route('student.classes.show', $classroom));

        $this->assertDatabaseHas('enrollments', ['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        $this->assertNotNull($invite->fresh()->accepted_at);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function revoked_invite_cannot_be_used_to_join(): void
    {
        $teacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $token = 'revoked-class-token';
        ClassInvite::create([
            'class_id' => $classroom->id, 'teacher_id' => $teacher->id,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'revoked_at' => now(),
        ]);

        $this->signInAsStudent();
        $this->post(route('student.classes.join'), ['invite_token' => $token])->assertStatus(422);
        $this->assertDatabaseCount('enrollments', 0);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function student_cannot_use_another_students_or_unenrolled_course_detail(): void
    {
        $student = User::factory()->student()->create();
        $this->actingAs($student);
        $classroom = Classroom::factory()->create();

        $this->get(route('student.classes.show', $classroom))->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_cannot_create_a_course_for_another_teacher_or_enroll_arbitrary_students(): void
    {
        $teacher = User::factory()->teacher()->create();
        $otherTeacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $otherTeacher->id]);
        $this->actingAs($teacher);

        $this->post(route('teacher.invites.store', $classroom))->assertForbidden();
        $this->assertDatabaseCount('class_invites', 0);
        $this->postJson("/api/classrooms/{$classroom->id}/enroll", ['student_ids' => [User::factory()->student()->create()->id]])->assertNotFound();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function expired_invite_leaves_enrollments_unchanged(): void
    {
        $teacher = User::factory()->teacher()->create();
        $course = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $token = 'expired-class-token';
        ClassInvite::create([
            'class_id' => $course->id,
            'teacher_id' => $teacher->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->subMinute(),
        ]);

        $this->signInAsStudent();
        $this->post(route('student.classes.join'), ['invite_token' => $token])->assertStatus(422);
        $this->assertDatabaseCount('enrollments', 0);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function joining_again_preserves_a_single_enrollment(): void
    {
        $teacher = User::factory()->teacher()->create();
        $course = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $student = $this->signInAsStudent();

        foreach (['first-invite', 'second-invite'] as $token) {
            ClassInvite::create([
                'class_id' => $course->id,
                'teacher_id' => $teacher->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDay(),
            ]);
            $this->post(route('student.classes.join'), ['invite_token' => $token])
                ->assertRedirect(route('student.classes.show', $course));
        }

        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseHas('enrollments', ['class_id' => $course->id, 'student_id' => $student->id]);
    }

}
