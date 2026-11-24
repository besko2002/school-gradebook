<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Classroom;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;

class ConcurrencyTest extends TestCase
{
    /**
     * Disable transaction wrapping for concurrency tests so independent DB connections
     * can observe committed rows and test actual PostgreSQL row-level locks.
     */
    public function beginDatabaseTransaction()
    {
        // No-op: independent connections need to see committed test fixtures
    }

    protected function tearDown(): void
    {
        DB::table('grades')->delete();
        DB::table('assessments')->delete();
        DB::table('enrollments')->delete();
        DB::table('classes')->delete();
        DB::table('users')->delete();

        parent::tearDown();
    }

    protected function getSecondaryConnection()
    {
        $defaultConfig = Config::get('database.connections.pgsql');
        Config::set('database.connections.pgsql_second', $defaultConfig);
        DB::purge('pgsql_second');
        return DB::connection('pgsql_second');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function score_edit_and_publish_use_same_row_lock_with_score_edit_first()
    {
        $teacher = $this->signInAsTeacher();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);

        $student = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);

        $assessment = Assessment::factory()->create([
            'class_id' => $classroom->id,
            'teacher_id' => $teacher->id,
            'status' => 'draft',
            'max_score' => 100,
        ]);
        Grade::create(['assessment_id' => $assessment->id, 'student_id' => $student->id, 'score' => 50]);

        $conn1 = DB::connection('pgsql');
        $conn2 = $this->getSecondaryConnection();

        // Lock Order 1: Score edit transaction acquires row lock FIRST
        $conn1->beginTransaction();
        $conn1->select('SELECT * FROM assessments WHERE id = ? FOR UPDATE', [$assessment->id]);

        // Independent connection (simulating concurrent publish) attempts to acquire lock NOWAIT
        $conn2Blocked = false;
        try {
            $conn2->beginTransaction();
            $conn2->select('SELECT * FROM assessments WHERE id = ? FOR UPDATE NOWAIT', [$assessment->id]);
        } catch (\Exception $e) {
            $conn2Blocked = true;
            $conn2->rollBack();
        }

        $this->assertTrue($conn2Blocked, 'Concurrent publish must be blocked while score edit holds row lock');

        // Score edit completes and commits
        $conn1->table('grades')
            ->where('assessment_id', $assessment->id)
            ->where('student_id', $student->id)
            ->update(['score' => 85]);
        $conn1->commit();

        // Now publish acquires lock on independent connection, sees updated score, and publishes
        $conn2->beginTransaction();
        $locked = $conn2->table('assessments')->where('id', $assessment->id)->lockForUpdate()->first();
        $this->assertEquals('draft', $locked->status);

        $grade = $conn2->table('grades')->where('assessment_id', $assessment->id)->where('student_id', $student->id)->first();
        $this->assertEquals(85, $grade->score);

        $conn2->table('assessments')->where('id', $assessment->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $teacher->id,
        ]);
        $conn2->commit();

        $assessment->refresh();
        $this->assertEquals('published', $assessment->status);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function score_edit_and_publish_use_same_row_lock_with_publish_first()
    {
        $teacher = $this->signInAsTeacher();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);

        $student = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);

        $assessment = Assessment::factory()->create([
            'class_id' => $classroom->id,
            'teacher_id' => $teacher->id,
            'status' => 'draft',
            'max_score' => 100,
        ]);
        Grade::create(['assessment_id' => $assessment->id, 'student_id' => $student->id, 'score' => 80]);

        $conn1 = DB::connection('pgsql');
        $conn2 = $this->getSecondaryConnection();

        // Lock Order 2: Publish transaction acquires row lock FIRST
        $conn1->beginTransaction();
        $conn1->select('SELECT * FROM assessments WHERE id = ? FOR UPDATE', [$assessment->id]);

        // Independent connection (simulating concurrent score edit) attempts lock NOWAIT
        $conn2Blocked = false;
        try {
            $conn2->beginTransaction();
            $conn2->select('SELECT * FROM assessments WHERE id = ? FOR UPDATE NOWAIT', [$assessment->id]);
        } catch (\Exception $e) {
            $conn2Blocked = true;
            $conn2->rollBack();
        }

        $this->assertTrue($conn2Blocked, 'Concurrent score edit must be blocked while publish holds row lock');

        // Publish marks assessment as published and commits
        $conn1->table('assessments')->where('id', $assessment->id)->update([
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $teacher->id,
        ]);
        $conn1->commit();

        // Now Score Edit proceeds on independent connection, checks status under lock, and is rejected
        $conn2->beginTransaction();
        $locked = $conn2->table('assessments')->where('id', $assessment->id)->lockForUpdate()->first();
        $canEdit = ($locked->status === 'draft');
        $conn2->rollBack();

        $this->assertFalse($canEdit, 'Score edit must be rejected after publish has completed');

        // Also verify via HTTP endpoint
        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment->id}/scores", [
            'grades' => [
                ['student_id' => $student->id, 'score' => 99],
            ],
        ]);
        $response->assertStatus(422);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function publishing_with_missing_scores_is_blocked()
    {
        $teacher = $this->signInAsTeacher();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);

        $students = User::factory()->count(3)->create(['role' => 'student']);
        foreach ($students as $student) {
            Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        }

        // Create assessment: snapshots 3 students with null scores
        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Midterm Exam',
            'max_score' => 100,
        ]);
        $assessmentId = $assessmentResponse->json('id');

        // Score only 2 of the 3 students
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/scores", [
            'grades' => [
                ['student_id' => $students[0]->id, 'score' => 80],
                ['student_id' => $students[1]->id, 'score' => 90],
            ],
        ]);

        // Try to publish - should be blocked (422) because student 3 has no score
        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/publish");
        $response->assertStatus(422);

        $assessment = Assessment::find($assessmentId);
        $this->assertEquals('draft', $assessment->status);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function publishing_with_empty_roster_is_blocked()
    {
        $teacher = $this->signInAsTeacher();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);

        // No students enrolled
        $assessmentResponse = $this->postJson("/api/classrooms/{$classroom->id}/assessments", [
            'title' => 'Empty Exam',
            'max_score' => 100,
        ]);
        $assessmentId = $assessmentResponse->json('id');

        // Try to publish with empty roster - should be blocked (422)
        $response = $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessmentId}/publish");
        $response->assertStatus(422);

        $assessment = Assessment::find($assessmentId);
        $this->assertEquals('draft', $assessment->status);
    }
}
