<?php

namespace Tests\Feature;

use App\Actions\QuarterGradebooks;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SanctumApiV1Test extends TestCase
{
    #[Test]
    public function sanctum_token_lifecycle_role_scoped_endpoints_and_inactive_user_blocking(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'api-admin@example.test']);
        $teacher = User::factory()->teacher()->create(['email' => 'api-teacher@example.test']);
        $otherTeacher = User::factory()->teacher()->create(['email' => 'api-other@example.test']);
        $student = User::factory()->student()->create([
            'name' => 'API Student',
            'email' => 'api-student@example.test',
            'student_number' => 'S-8801',
        ]);
        $inactive = User::factory()->student()->create([
            'email' => 'api-inactive@example.test',
            'is_active' => false,
        ]);

        $year = SchoolYear::create(['name' => '2026-2027']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Fall 2026']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);

        $classroom = Classroom::factory()->create([
            'name' => 'Algorithms',
            'code' => 'CS-301',
            'teacher_id' => $teacher->id,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
            'credit_hours' => 3.00,
        ]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);

        // Publish a semester grade and record an attendance session.
        $this->actingAs($teacher);
        $gb = app(QuarterGradebooks::class);
        $book = $gb->open($classroom, $quarter);
        $item = $gb->assessment($book, ['title' => 'Project', 'category' => 'general', 'max_score' => 100]);
        $item->grades()->where('student_id', $student->id)->update(['score' => 88]);
        $gb->publish($book);
        $gb->semester($classroom);

        $session = AttendanceSession::create([
            'class_id' => $classroom->id,
            'session_date' => '2026-10-15',
            'topic' => 'Graphs',
            'recorded_by' => $teacher->id,
        ]);
        AttendanceRecord::create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);
        auth()->logout();

        // Invalid credentials and inactive accounts cannot issue tokens.
        $this->postJson('/api/v1/tokens', [
            'email' => $student->email,
            'password' => 'wrong-password',
        ])->assertUnauthorized();
        $this->postJson('/api/v1/tokens', [
            'email' => $inactive->email,
            'password' => 'password',
        ])->assertUnauthorized();

        // Student issues Sanctum Bearer token.
        $studentToken = $this->postJson('/api/v1/tokens', [
            'email' => $student->email,
            'password' => 'password',
            'device_name' => 'student-ios',
        ])->assertCreated()->json('access_token');

        $this->withToken($studentToken)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', $student->email)
            ->assertJsonPath('data.academic_standing.gpa', '3.00');

        $this->withToken($studentToken)->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'CS-301');

        $this->withToken($studentToken)->getJson("/api/v1/classes/{$classroom->id}/attendance")
            ->assertOk()
            ->assertJsonPath('data.summary.attendance_rate', '100.00');

        // Student cannot access class at-risk analytics.
        $this->withToken($studentToken)->getJson("/api/v1/classes/{$classroom->id}/at-risk")
            ->assertForbidden();

        // Student retrieves official transcript via API v1.
        $this->withToken($studentToken)->getJson("/api/v1/transcripts/{$semester->id}")
            ->assertOk()
            ->assertJsonPath('data.standing.gpa', '3.00')
            ->assertJsonPath('data.courses.0.letter', 'B');

        // Teacher token accesses class attendance and at-risk analytics; unassigned teacher gets 403.
        $this->app['auth']->forgetGuards();
        $teacherToken = $this->postJson('/api/v1/tokens', [
            'email' => $teacher->email,
            'password' => 'password',
        ])->assertCreated()->json('access_token');

        $this->app['auth']->forgetGuards();
        $this->withToken($teacherToken)->getJson("/api/v1/classes/{$classroom->id}/attendance")
            ->assertOk()
            ->assertJsonCount(1, 'data.sessions');

        $this->withToken($teacherToken)->getJson("/api/v1/classes/{$classroom->id}/at-risk")
            ->assertOk()
            ->assertJsonPath('data.summary.total', 1);

        $this->app['auth']->forgetGuards();
        $otherToken = $this->postJson('/api/v1/tokens', [
            'email' => $otherTeacher->email,
            'password' => 'password',
        ])->assertCreated()->json('access_token');

        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson("/api/v1/classes/{$classroom->id}/at-risk")
            ->assertForbidden();
        $this->withToken($otherToken)->getJson("/api/v1/classes/{$classroom->id}/attendance")
            ->assertForbidden();

        // Admin token retrieves student transcript by student_id.
        $this->app['auth']->forgetGuards();
        $adminToken = $this->postJson('/api/v1/tokens', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertCreated()->json('access_token');

        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson("/api/v1/transcripts/{$semester->id}?student_id={$student->id}")
            ->assertOk()
            ->assertJsonPath('data.standing.gpa', '3.00');

        // Token revocation immediately blocks subsequent requests.
        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)->deleteJson('/api/v1/tokens/current')->assertOk();
        // Reset resolved auth guard between requests in the same test process.
        $this->app['auth']->forgetGuards();
        $this->withToken($studentToken)->getJson('/api/v1/me')->assertUnauthorized();

        // Deactivating an account immediately blocks its existing Sanctum token.
        $teacher->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->withToken($teacherToken)->getJson('/api/v1/me')->assertUnauthorized();
    }
}
