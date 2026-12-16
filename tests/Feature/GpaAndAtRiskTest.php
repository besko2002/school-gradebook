<?php

namespace Tests\Feature;

use App\Actions\AcademicStanding;
use App\Actions\DetectAtRiskStudents;
use App\Actions\QuarterGradebooks;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GradingScale;
use App\Models\Quarter;
use App\Models\Quiz;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\User;
use App\Support\PublishedResults;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GpaAndAtRiskTest extends TestCase
{
    #[Test]
    public function grading_scale_and_weighted_gpa_engine_compute_exact_bcmath_results_without_manual_seeding(): void
    {
        // Zero rows in grading_scales -> built-in default 4.0 scale works immediately.
        $this->assertSame(0, GradingScale::count());
        $this->assertSame('A', PublishedResults::letterGrade('90.00'));
        $this->assertSame('4.00', PublishedResults::gpaPoints('95.50'));
        $this->assertSame('B', PublishedResults::letterGrade('89.99'));
        $this->assertSame('3.00', PublishedResults::gpaPoints('80.00'));
        $this->assertSame('C', PublishedResults::letterGrade('75.00'));
        $this->assertSame('D', PublishedResults::letterGrade('60.00'));
        $this->assertSame('F', PublishedResults::letterGrade('59.99'));

        // Weighted GPA: 3-credit A (4.00) + 1-credit B (3.00) => 15 / 4 = 3.75 (Dean's List).
        $weighted = AcademicStanding::weightedGpa([
            ['grade' => '94.00', 'credit_hours' => '3.00'],
            ['grade' => '84.00', 'credit_hours' => '1.00'],
        ]);
        $this->assertSame('4.00', $weighted['total_credits']);
        $this->assertSame('15.00', $weighted['quality_points']);
        $this->assertSame('3.75', $weighted['gpa']);
        $this->assertSame('91.50', $weighted['average_percentage']);
        $this->assertSame("Dean's List", $weighted['standing']);

        // Custom DB grading scale overrides defaults cleanly.
        GradingScale::create(['name' => 'Honors 4.5', 'letter' => 'A+', 'min_percentage' => 95.00, 'max_percentage' => 100.00, 'gpa_points' => 4.50, 'is_default' => true, 'sort_order' => 1]);
        GradingScale::create(['name' => 'Honors 4.5', 'letter' => 'A', 'min_percentage' => 85.00, 'max_percentage' => 94.99, 'gpa_points' => 4.00, 'is_default' => true, 'sort_order' => 2]);
        GradingScale::create(['name' => 'Honors 4.5', 'letter' => 'F', 'min_percentage' => 0.00, 'max_percentage' => 84.99, 'gpa_points' => 0.00, 'is_default' => true, 'sort_order' => 3]);

        $custom = AcademicStanding::forPercentage('96.00');
        $this->assertSame('A+', $custom['letter']);
        $this->assertSame('4.50', $custom['gpa_points']);
    }

    #[Test]
    public function at_risk_engine_identifies_high_and_low_risk_students_with_explainable_reasons_on_dashboards(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $struggling = User::factory()->student()->create(['name' => 'Struggling Student', 'student_number' => 'S-9001']);
        $thriving = User::factory()->student()->create(['name' => 'Thriving Student', 'student_number' => 'S-9002']);

        $year = SchoolYear::create(['name' => '2026-2027']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Fall 2026']);
        $q1 = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);
        $q2 = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q2']);

        $classroom = Classroom::factory()->create([
            'name' => 'Calculus I',
            'teacher_id' => $teacher->id,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
        ]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $struggling->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $thriving->id, 'status' => 'active']);

        // Quarter 1: Struggling gets 72%, Thriving gets 95%.
        $this->actingAs($teacher);
        $gb = app(QuarterGradebooks::class);
        $book1 = $gb->open($classroom, $q1);
        $a1 = $gb->assessment($book1, ['title' => 'Q1 Exam', 'category' => 'general', 'max_score' => 100]);
        $a1->grades()->where('student_id', $struggling->id)->update(['score' => 72]);
        $a1->grades()->where('student_id', $thriving->id)->update(['score' => 95]);
        $gb->publish($book1);

        // Quarter 2 (draft): Struggling drops to 55% and leaves another assessment missing; Thriving has 96% and 94%.
        $book2 = $gb->open($classroom, $q2);
        $a2 = $gb->assessment($book2, ['title' => 'Q2 Exam', 'category' => 'general', 'max_score' => 100]);
        $a2->grades()->where('student_id', $struggling->id)->update(['score' => 55]);
        $a2->grades()->where('student_id', $thriving->id)->update(['score' => 96]);
        $a3 = $gb->assessment($book2, ['title' => 'Q2 Lab', 'category' => 'project', 'max_score' => 100]);
        $a3->grades()->where('student_id', $thriving->id)->update(['score' => 94]);
        // Struggling has score=null on Q2 Lab (1 missing assessment).

        // Published quiz: Struggling never submits; Thriving submits.
        $quiz = Quiz::create([
            'class_id' => $classroom->id,
            'created_by' => $teacher->id,
            'title' => 'Limits Check',
            'duration_minutes' => 10,
            'questions' => [['prompt' => '1+1?', 'choices' => ['2', '3'], 'correct' => 0]],
            'published_at' => now(),
        ]);
        $quiz->attempts()->create([
            'student_id' => $thriving->id,
            'started_at' => now()->subMinutes(5),
            'deadline_at' => now()->addMinutes(5),
            'submitted_at' => now(),
            'answers' => [0],
            'score' => 1,
        ]);

        // Attendance: 3 unexcused absences out of 4 sessions for Struggling (25% rate); 100% for Thriving.
        foreach (['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04'] as $i => $date) {
            $session = AttendanceSession::create([
                'class_id' => $classroom->id,
                'session_date' => $date,
                'recorded_by' => $teacher->id,
            ]);
            AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'student_id' => $struggling->id,
                'status' => $i === 0 ? 'present' : 'absent',
            ]);
            AttendanceRecord::create([
                'attendance_session_id' => $session->id,
                'student_id' => $thriving->id,
                'status' => 'present',
            ]);
        }

        $result = app(DetectAtRiskStudents::class)->forClassroom($classroom);
        $this->assertSame(1, $result['summary']['high']);
        $this->assertSame(1, $result['summary']['low']);

        $byId = collect($result['students'])->keyBy('student_id');
        $highRisk = $byId->get($struggling->id);
        $lowRisk = $byId->get($thriving->id);

        $this->assertSame('high', $highRisk['risk_level']);
        $this->assertGreaterThanOrEqual(80, $highRisk['risk_score']);
        $this->assertNotEmpty($highRisk['reasons']);
        $joinedReasons = implode(' | ', $highRisk['reasons']);
        $this->assertStringContainsString('Failing current grade', $joinedReasons);
        $this->assertStringContainsString('Declining quarter trend', $joinedReasons);
        $this->assertStringContainsString('missing assessment', $joinedReasons);
        $this->assertStringContainsString('unsubmitted quiz', $joinedReasons);
        $this->assertStringContainsString('Low attendance rate', $joinedReasons);
        $this->assertStringContainsString('3 unexcused absences', $joinedReasons);

        $this->assertSame('low', $lowRisk['risk_level']);
        $this->assertSame(0, $lowRisk['risk_score']);
        $this->assertSame([], $lowRisk['reasons']);

        // Alerts appear on both teacher and admin dashboards.
        $this->actingAs($teacher)->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('At-risk early warnings')
            ->assertSee('Struggling Student')
            ->assertSee('Failing current grade');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('At-risk early warnings')
            ->assertSee('Struggling Student')
            ->assertSee('High-risk alerts');
    }
}
