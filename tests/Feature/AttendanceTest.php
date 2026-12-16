<?php

namespace Tests\Feature;

use App\Actions\GuardianAccess;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudentLink;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    #[Test]
    public function teacher_can_record_and_update_class_attendance_while_enforcing_roster_and_policy_boundaries(): void
    {
        $teacher = User::factory()->teacher()->create();
        $otherTeacher = User::factory()->teacher()->create();
        $studentA = User::factory()->student()->create(['name' => 'Alice Student']);
        $studentB = User::factory()->student()->create(['name' => 'Bob Student']);
        $outsider = User::factory()->student()->create(['name' => 'Outsider Student']);

        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $studentA->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $studentB->id, 'status' => 'active']);

        // Other teacher and students cannot access teacher attendance controls.
        $this->actingAs($otherTeacher)->get(route('attendance.index', $classroom))->assertForbidden();
        $this->actingAs($studentA)->get(route('attendance.index', $classroom))->assertForbidden();

        // Teacher cannot mark attendance for a non-enrolled student.
        $this->actingAs($teacher)->post(route('attendance.store', $classroom), [
            'session_date' => '2026-10-01',
            'topic' => 'Intro',
            'records' => [
                ['student_id' => $outsider->id, 'status' => 'present', 'notes' => ''],
            ],
        ])->assertStatus(422);
        $this->assertDatabaseCount('attendance_sessions', 0);

        // Valid bulk attendance submission.
        $this->post(route('attendance.store', $classroom), [
            'session_date' => '2026-10-01',
            'topic' => 'Algebra Basics',
            'records' => [
                ['student_id' => $studentA->id, 'status' => 'present', 'notes' => 'On time'],
                ['student_id' => $studentB->id, 'status' => 'absent', 'notes' => 'Unexcused absence'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_records', 2);

        // Re-submitting the same date updates idempotently without duplicating session or records.
        $this->post(route('attendance.store', $classroom), [
            'session_date' => '2026-10-01',
            'topic' => 'Algebra Basics (Updated)',
            'records' => [
                ['student_id' => $studentA->id, 'status' => 'late', 'notes' => '5 min late'],
                ['student_id' => $studentB->id, 'status' => 'excused', 'notes' => 'Doctor note'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_records', 2);
        $this->assertSame('late', AttendanceRecord::where('student_id', $studentA->id)->firstOrFail()->status);
        $this->assertSame('excused', AttendanceRecord::where('student_id', $studentB->id)->firstOrFail()->status);

        $this->get(route('attendance.index', $classroom))
            ->assertOk()
            ->assertSee('Algebra Basics (Updated)')
            ->assertSee('Alice Student')
            ->assertSee('Bob Student');
    }

    #[Test]
    public function student_views_only_own_attendance_and_guardian_sees_linked_students_attendance_rate(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create(['name' => 'Linked Student']);
        $classmate = User::factory()->student()->create(['name' => 'Private Classmate']);

        $classroom = Classroom::factory()->create(['name' => 'Physics 101', 'teacher_id' => $teacher->id]);
        $otherClass = Classroom::factory()->create(['name' => 'Art 101', 'teacher_id' => $teacher->id]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $classmate->id, 'status' => 'active']);

        foreach ([
            ['2026-10-01', 'present', 'absent'],
            ['2026-10-02', 'present', 'present'],
            ['2026-10-03', 'absent', 'present'],
            ['2026-10-04', 'late', 'present'],
        ] as [$date, $studentStatus, $classmateStatus]) {
            $session = AttendanceSession::create([
                'class_id' => $classroom->id,
                'session_date' => $date,
                'topic' => "Lesson {$date}",
                'recorded_by' => $teacher->id,
            ]);
            AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'student_id' => $student->id,
                'status' => $studentStatus,
                'notes' => 'Own note '.$date,
            ]);
            AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'student_id' => $classmate->id,
                'status' => $classmateStatus,
                'notes' => 'Secret classmate note '.$date,
            ]);
        }

        // Student sees 3/4 = 75.00% attendance rate and never sees classmate notes.
        $this->actingAs($student)->get(route('student.attendance'))
            ->assertOk()
            ->assertSee('75.00%')
            ->assertSee('Own note 2026-10-01')
            ->assertDontSee('Secret classmate note');

        $this->get(route('student.classes.attendance', $classroom))
            ->assertOk()
            ->assertSee('75.00%')
            ->assertDontSee('Secret classmate note');

        $this->get(route('student.classes.attendance', $otherClass))->assertForbidden();

        // Guardian portal displays read-only attendance overview for the linked student only.
        $guardian = Guardian::create(['name' => 'Parent Guardian', 'email' => 'att-guardian@example.test']);
        GuardianStudentLink::create([
            'guardian_id' => $guardian->id,
            'student_id' => $student->id,
            'linked_by' => $admin->id,
        ]);
        $token = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        [$raw] = app(GuardianAccess::class)->redeem($token);

        auth()->logout();
        $this->withCookie(GuardianAccess::COOKIE, $raw)
            ->get(route('guardian.index'))
            ->assertOk()
            ->assertSee('Attendance overview')
            ->assertSee('75.00% attendance rate')
            ->assertDontSee('Private Classmate');
    }
}
