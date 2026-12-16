<?php

namespace Tests\Feature;

use App\Actions\BuildStudentTranscript;
use App\Actions\CorrectPublishedGrade;
use App\Actions\GuardianAccess;
use App\Actions\QuarterGradebooks;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudentLink;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OfficialTranscriptAndVerificationTest extends TestCase
{
    #[Test]
    public function official_transcript_aggregates_multi_subject_gpa_corrections_attendance_and_public_cryptographic_verification(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create([
            'name' => 'Elena Vance',
            'email' => 'elena.private@example.test',
            'student_number' => 'S-7742',
        ]);
        $classmate = User::factory()->student()->create(['name' => 'Other Student']);

        $year = SchoolYear::create(['name' => '2026-2027']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Fall 2026']);
        $emptySemester = Semester::create(['school_year_id' => $year->id, 'name' => 'Spring 2027']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);

        // Course 1: 3.00 credits, 92% (A, 4.00 pts)
        $math = Classroom::factory()->create([
            'name' => 'Calculus',
            'code' => 'MATH-201',
            'teacher_id' => $teacher->id,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
            'credit_hours' => 3.00,
        ]);
        // Course 2: 1.00 credit, 82% (B, 3.00 pts)
        $lab = Classroom::factory()->create([
            'name' => 'Physics Lab',
            'code' => 'PHYS-102',
            'teacher_id' => $teacher->id,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
            'credit_hours' => 1.00,
        ]);

        foreach ([$math, $lab] as $course) {
            Enrollment::create(['class_id' => $course->id, 'student_id' => $student->id, 'status' => 'active']);
            Enrollment::create(['class_id' => $course->id, 'student_id' => $classmate->id, 'status' => 'active']);
        }

        $this->actingAs($teacher);
        $gb = app(QuarterGradebooks::class);

        $mathBook = $gb->open($math, $quarter);
        $mathItem = $gb->assessment($mathBook, ['title' => 'Final', 'category' => 'general', 'max_score' => 100]);
        $mathItem->grades()->where('student_id', $student->id)->update(['score' => 92]);
        $mathItem->grades()->where('student_id', $classmate->id)->update(['score' => 70]);
        $gb->publish($mathBook);
        $gb->semester($math);

        $labBook = $gb->open($lab, $quarter);
        $labItem = $gb->assessment($labBook, ['title' => 'Lab Exam', 'category' => 'general', 'max_score' => 100]);
        $labItem->grades()->where('student_id', $student->id)->update(['score' => 82]);
        $labItem->grades()->where('student_id', $classmate->id)->update(['score' => 75]);
        $labQuarterPub = $gb->publish($labBook);
        $gb->semester($lab);

        // Attendance in semester: 1 present, 0 absent -> 100.00%.
        $session = AttendanceSession::create([
            'class_id' => $math->id,
            'session_date' => '2026-10-10',
            'recorded_by' => $teacher->id,
        ]);
        AttendanceRecord::create([
            'attendance_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'present',
        ]);

        // Student views printable transcript.
        $response = $this->actingAs($student)->get(route('student.transcript', $semester));
        $response->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertSee('Official Academic Transcript')
            ->assertSee('Elena Vance')
            ->assertSee('3.75')
            ->assertSee('4.00')
            ->assertSee('Calculus')
            ->assertSee('Physics Lab')
            ->assertSee('100.00%')
            ->assertDontSee('Other Student');

        $transcript = $response->viewData('transcript');
        $code = $transcript['verification']['code'];
        $digest = $transcript['verification']['digest'];

        // Deterministic code & digest on repeated builds.
        $rebuilt = app(BuildStudentTranscript::class)->forSemester($student, $semester);
        $this->assertSame($code, $rebuilt['verification']['code']);
        $this->assertSame($digest, $rebuilt['verification']['digest']);

        // Semester with no published reports returns 404.
        $this->get(route('student.transcript', $emptySemester))->assertNotFound();

        // Public verification works without authentication and leaks no sensitive PII.
        auth()->logout();
        $this->get(route('transcripts.verify', $code))
            ->assertOk()
            ->assertSee('Record verified')
            ->assertSee('E. V.')
            ->assertSee('****42')
            ->assertSee('3.75')
            ->assertSee($digest)
            ->assertDontSee('Elena Vance')
            ->assertDontSee('elena.private@example.test')
            ->assertDontSee('Other Student');

        $this->getJson(route('transcripts.verify', $code))
            ->assertOk()
            ->assertJson([
                'verified' => true,
                'code' => $code,
                'digest' => $digest,
                'student_initials' => 'E. V.',
                'student_number_masked' => '****42',
                'gpa' => '3.75',
                'total_credits' => '4.00',
                'course_count' => 2,
            ]);

        $this->getJson(route('transcripts.verify', 'TR-INVALID000000000'))->assertNotFound()->assertJson(['verified' => false]);

        // Linked guardian can open the official transcript; unlinked student is forbidden.
        $guardian = Guardian::create(['name' => 'Vance Guardian', 'email' => 'vance-g@example.test']);
        GuardianStudentLink::create(['guardian_id' => $guardian->id, 'student_id' => $student->id, 'linked_by' => $admin->id]);
        $token = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        [$raw] = app(GuardianAccess::class)->redeem($token);

        $this->withCookie(GuardianAccess::COOKIE, $raw)
            ->get(route('guardian.transcript', [$student, $semester]))
            ->assertOk()
            ->assertSee('Elena Vance')
            ->assertSee($code);

        $this->withCookie(GuardianAccess::COOKIE, $raw)
            ->get(route('guardian.transcript', [$classmate, $semester]))
            ->assertForbidden();

        // Append-only correction on Physics Lab (82 -> 95) updates transcript GPA to 4.00 and produces a new digest/code.
        $this->actingAs($admin);
        app(CorrectPublishedGrade::class)->correct(
            $labQuarterPub,
            $student,
            [(int) $labItem->id => 95],
            'Lab rubric re-check',
            $admin,
        );

        $corrected = app(BuildStudentTranscript::class)->forSemester($student, $semester);
        $this->assertSame('4.00', $corrected['standing']['gpa']);
        $this->assertNotSame($code, $corrected['verification']['code']);
        $this->assertNotSame($digest, $corrected['verification']['digest']);
        $this->getJson(route('transcripts.verify', $corrected['verification']['code']))
            ->assertOk()
            ->assertJson(['verified' => true, 'gpa' => '4.00']);
    }
}
