<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Classroom;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\Enrollment;

class AssessmentTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_can_create_an_assessment()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Midterm Exam',
            'max_score' => 100,
            'category' => 'exam',
        ]);

        $response->assertStatus(201);

        $assessment = Assessment::find($response->json('id'));
        $this->assertNotNull($assessment);
        $this->assertEquals('Midterm Exam', $assessment->title);
        $this->assertSame('exam', $assessment->category);
        $this->assertEquals(100, $assessment->max_score);
        $this->assertEquals('draft', $assessment->status);
        $this->assertEquals($classroom->id, $assessment->class_id);
        $this->assertEquals($teacher->id, $assessment->teacher_id);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function assessment_snapshots_current_roster_into_grade_rows()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        // Enroll 3 students
        $students = User::factory()->count(3)->create(['role' => 'student']);
        foreach ($students as $student) {
            Enrollment::create([
                'class_id' => $classroom->id,
                'student_id' => $student->id,
                'status' => 'active',
            ]);
        }

        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Midterm Exam',
            'max_score' => 100,
        ]);

        $response->assertStatus(201);

        // Verify grade rows created for all enrolled students
        $grades = Grade::where('assessment_id', $response->json('id'))->get();

        $this->assertCount(3, $grades, 'Should have one grade row per enrolled student');

        foreach ($grades as $grade) {
            $this->assertNull($grade->score, 'New grades should have null score (ungraded)');
            $this->assertTrue(
                User::where('id', $grade->student_id)->where('role', 'student')->exists(),
                'Grade student should be a student'
            );
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_can_save_scores_while_assessment_is_draft()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $students = User::factory()->count(3)->create(['role' => 'student']);
        foreach ($students as $student) {
            Enrollment::create([
                'class_id' => $classroom->id,
                'student_id' => $student->id,
                'status' => 'active',
            ]);
        }

        // Create assessment
        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Midterm Exam',
            'max_score' => 100,
        ]);
        $assessmentId = $assessmentResponse->json('id');

        // Save scores
        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
            'grades' => [
                ['student_id' => $students[0]->id, 'score' => 85],
                ['student_id' => $students[1]->id, 'score' => 92],
                ['student_id' => $students[2]->id, 'score' => 78],
            ],
        ]);

        $response->assertStatus(200);

        // Verify grades saved
        foreach ($students as $i => $student) {
            $grade = Grade::where('assessment_id', $assessmentId)
                ->where('student_id', $student->id)
                ->first();

            $this->assertNotNull($grade);
            $this->assertEquals([85, 92, 78][$i], $grade->score);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_cannot_save_scores_to_published_assessment()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $students = User::factory()->count(2)->create(['role' => 'student']);
        foreach ($students as $student) {
            Enrollment::create([
                'class_id' => $classroom->id,
                'student_id' => $student->id,
                'status' => 'active',
            ]);
        }

        // Create assessment
        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Midterm Exam',
            'max_score' => 100,
        ]);
        $assessmentId = $assessmentResponse->json('id');

        // Score all students first
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
            'grades' => [
                ['student_id' => $students[0]->id, 'score' => 85],
                ['student_id' => $students[1]->id, 'score' => 90],
            ],
        ]);

        // Publish
        $publishResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/publish");
        $publishResponse->assertStatus(200);

        // Try to save scores to published assessment - should fail
        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
            'grades' => [
                ['student_id' => $students[0]->id, 'score' => 99],
            ],
        ]);

        $response->assertStatus(422);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_cannot_save_scores_above_maximum()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $students = User::factory()->count(1)->create(['role' => 'student']);
        Enrollment::create([
            'class_id' => $classroom->id,
            'student_id' => $students[0]->id,
            'status' => 'active',
        ]);

        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Quiz',
            'max_score' => 20,
        ]);
        $assessmentId = $assessmentResponse->json('id');

        // Try to save score above max (25 > 20)
        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
            'grades' => [
                ['student_id' => $students[0]->id, 'score' => 25],
            ],
        ]);

        $response->assertStatus(422);

        $grade = Grade::where('assessment_id', $assessmentId)
            ->where('student_id', $students[0]->id)
            ->first();
        $this->assertNull($grade->score);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function teacher_access_is_scoped_to_assigned_classes()
    {
        $teacher1 = $this->signInAsTeacher();
        $teacher2 = User::factory()->teacher()->create();

        $classroom2 = Classroom::factory()->create([
            'teacher_id' => $teacher2->id,
        ]);

        // Teacher 1 tries to create assessment in Teacher 2's classroom
        $response = $this->postJson("/api/classrooms/{$classroom2->id}/assessments", [
            'title' => 'Hacked Exam',
            'max_score' => 100,
        ]);
        $response->assertStatus(403);

        // Create assessment owned by Teacher 2
        $assessment = Assessment::factory()->create([
            'class_id' => $classroom2->id,
            'teacher_id' => $teacher2->id,
            'status' => 'draft',
        ]);

        // Teacher 1 tries to save scores on Teacher 2's assessment
        $response = $this->postJson("/api/classrooms/{$classroom2->id}/assessments/{$assessment->id}/scores", [
            'grades' => [
                ['student_id' => 1, 'score' => 50],
            ],
        ]);
        $response->assertStatus(403);

        // Teacher 1 tries to publish Teacher 2's assessment
        $response = $this->postJson("/api/classrooms/{$classroom2->id}/assessments/{$assessment->id}/publish");
        $response->assertStatus(403);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function student_cannot_see_draft_assessment_results()
    {
        $teacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $student = User::factory()->student()->create();
        Enrollment::create([
            'class_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        // Assessment is in draft status
        Assessment::factory()->create([
            'class_id' => $classroom->id,
            'teacher_id' => $teacher->id,
            'status' => 'draft',
        ]);

        // Student signs in and checks results
        $this->actingAs($student);
        $response = $this->getJson('/api/students/results');

        $response->assertStatus(200);
        $this->assertEmpty($response->json('grades'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function student_cannot_see_another_students_results()
    {
        $teacher = User::factory()->teacher()->create();
        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $student1 = User::factory()->student()->create();
        $student2 = User::factory()->student()->create();

        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student1->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student2->id, 'status' => 'active']);

        // Create published assessment
        $assessment = Assessment::factory()->create([
            'class_id' => $classroom->id,
            'teacher_id' => $teacher->id,
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $teacher->id,
        ]);

        Grade::create(['assessment_id' => $assessment->id, 'student_id' => $student1->id, 'score' => 95]);
        Grade::create(['assessment_id' => $assessment->id, 'student_id' => $student2->id, 'score' => 70]);

        // Student 1 checks results
        $this->actingAs($student1);
        $response = $this->getJson('/api/students/results');

        $response->assertStatus(200);
        $grades = $response->json('grades');

        $this->assertCount(1, $grades);
        $this->assertEquals(95, $grades[0]['score']);

        $this->getJson("/api/assessments/{$assessment->id}")
            ->assertOk()
            ->assertJsonCount(1, 'grades')
            ->assertJsonPath('grades.0.student_id', $student1->id);
        $this->getJson("/api/classrooms/{$classroom->id}/assessments/{$assessment->id}")
            ->assertOk()
            ->assertJsonCount(1, 'grades')
            ->assertJsonPath('grades.0.student_id', $student1->id);
        $this->getJson("/api/classrooms/{$classroom->id}")
            ->assertOk()
            ->assertJsonCount(1, 'enrollments')
            ->assertJsonPath('enrollments.0.student_id', $student1->id);
        $this->getJson('/api/classrooms')
            ->assertOk()
            ->assertJsonCount(1, '0.enrollments')
            ->assertJsonPath('0.enrollments.0.student_id', $student1->id);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function repeated_publish_returns_existing_result()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $student = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);

        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Midterm Exam',
            'max_score' => 100,
        ]);
        $assessmentId = $assessmentResponse->json('id');

        // Score student
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
            'grades' => [
                ['student_id' => $student->id, 'score' => 88],
            ],
        ]);

        // First publish
        $publish1 = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/publish");
        $publish1->assertStatus(200);
        $firstPublishedAt = $publish1->json('published_at');

        // Second publish
        $publish2 = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/publish");
        $publish2->assertStatus(200);
        $secondPublishedAt = $publish2->json('published_at');

        $this->assertEquals($firstPublishedAt, $secondPublishedAt);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function late_enrollment_only_affects_future_assessments()
    {
        $teacher = $this->signInAsTeacher();

        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
        ]);

        $student1 = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student1->id, 'status' => 'active']);

        // Assessment 1 snapshots student 1 only
        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Exam 1',
            'max_score' => 100,
        ]);
        $assessment1Id = $assessmentResponse->json('id');

        // Student 2 enrolls later
        $student2 = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student2->id, 'status' => 'active']);

        // Assessment 1 should still have only 1 grade row
        $this->assertCount(1, Grade::where('assessment_id', $assessment1Id)->get());

        // Score student 1 and publish Assessment 1 - should succeed despite student 2 not having a score
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment1Id}/scores", [
            'grades' => [
                ['student_id' => $student1->id, 'score' => 90],
            ],
        ])->assertStatus(200);

        $publishResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment1Id}/publish");
        $publishResponse->assertStatus(200);

        // Future Assessment 2 will snapshot both students
        $assessmentResponse2 = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Exam 2',
            'max_score' => 100,
        ]);
        $assessment2Id = $assessmentResponse2->json('id');
        $this->assertCount(2, Grade::where('assessment_id', $assessment2Id)->get());
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function course_totals_include_published_zero_scores_and_exclude_drafts(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);

        foreach ([
            ['Published quiz', 50, 25, 'published', 'quiz'],
            ['Published exam', 100, 0, 'published', 'exam'],
            ['Hidden draft', 100, null, 'draft', 'project'],
        ] as [$title, $max, $score, $status, $category]) {
            $assessment = Assessment::factory()->create([
                'class_id' => $classroom->id, 'teacher_id' => $teacher->id,
                'title' => $title, 'max_score' => $max, 'status' => $status, 'category' => $category,
            ]);
            Grade::create(['assessment_id' => $assessment->id, 'student_id' => $student->id, 'score' => $score]);
        }

        $this->actingAs($student)->get(route('student.classes.show', $classroom))
            ->assertOk()->assertSee('16.7%')->assertSee('25 / 150 points')
            ->assertSee('Published exam')->assertDontSee('Hidden draft');

        $this->actingAs($teacher)->get(route('teacher.classes.show', ['classroom' => $classroom, 'needs_grading' => 1]))
            ->assertOk()->assertSee('Hidden draft')->assertDontSee('Published exam');
    }

}
