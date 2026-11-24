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
    public function registration_creates_student_even_if_teacher_role_is_submitted(): void
    {
        $this->post(route('register.post'), [
            'name' => 'New User', 'email' => 'new@example.test', 'password' => 'password123',
            'password_confirmation' => 'password123', 'role' => 'teacher',
        ])->assertRedirect(route('student.results'));

        $this->assertDatabaseHas('users', ['email' => 'new@example.test', 'role' => 'student']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function legacy_admin_account_cannot_sign_in_to_the_portal(): void
    {
        User::factory()->admin()->create(['email' => 'legacy-admin@example.test']);

        $this->from(route('login'))
            ->post(route('login.post'), ['email' => 'legacy-admin@example.test', 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function invite_registration_enrolls_student_and_consumes_invite(): void
    {
        $teacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $token = 'one-time-class-token';
        $invite = ClassInvite::create([
            'class_id' => $classroom->id, 'teacher_id' => $teacher->id,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ]);

        $this->post(route('register.post'), [
            'name' => 'Invited Student', 'email' => 'invited@example.test', 'password' => 'password123',
            'password_confirmation' => 'password123', 'invite_token' => $token,
        ])->assertRedirect(route('student.results'));

        $student = User::where('email', 'invited@example.test')->firstOrFail();
        $this->assertSame('student', $student->role);
        $this->assertDatabaseHas('enrollments', ['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        $this->assertNotNull($invite->fresh()->accepted_at);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function expired_or_revoked_invite_cannot_register_or_join(): void
    {
        $teacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        $token = 'revoked-class-token';
        ClassInvite::create([
            'class_id' => $classroom->id, 'teacher_id' => $teacher->id,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'revoked_at' => now(),
        ]);

        $this->post(route('register.post'), [
            'name' => 'Blocked Student', 'email' => 'blocked@example.test', 'password' => 'password123',
            'password_confirmation' => 'password123', 'invite_token' => $token,
        ])->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.test']);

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
