<?php

namespace Tests\Feature;

use App\Actions\QuarterGradebooks;
use App\Models\{Classroom, Enrollment, Quarter, SchoolYear, Semester, User};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\{Config, DB};
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QuarterConcurrencyTest extends TestCase
{
    // Independent PostgreSQL connections must see committed fixtures.
    public function beginDatabaseTransaction() {}

    protected function tearDown(): void
    {
        DB::purge('quarter_contender');
        // Only the dedicated .env.testing DB is ever used by this test suite.
        DB::statement('TRUNCATE users, classes, school_years CASCADE');
        parent::tearDown();
    }

    private function fixture(): array
    {
        $teacher = $this->signInAsTeacher();
        $student = User::factory()->student()->create();
        $year = SchoolYear::create(['name' => 'Lock year']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Lock semester']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Lock quarter']);
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id, 'semester_id' => $semester->id]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        $action = app(QuarterGradebooks::class);
        $book = $action->open($classroom, $quarter);
        $assessment = $action->assessment($book, ['title' => 'Lock assessment', 'category' => 'general', 'max_score' => 100]);
        $assessment->grades()->update(['score' => 50]);
        return [$classroom, $student, $book, $assessment];
    }

    private function observeContention(int $bookId, object $result): void
    {
        Config::set('database.connections.quarter_contender', Config::get('database.connections.pgsql'));
        DB::purge('quarter_contender');
        DB::listen(function (QueryExecuted $query) use ($bookId, $result) {
            if ($result->observed || $query->connectionName !== 'pgsql'
                || !str_contains($query->sql, 'quarter_gradebooks') || !str_contains($query->sql, 'for update')) return;
            $result->observed = true;
            $connection = DB::connection('quarter_contender');
            $connection->beginTransaction();
            try {
                $connection->select('SELECT id FROM quarter_gradebooks WHERE id = ? FOR UPDATE NOWAIT', [$bookId]);
            } catch (\Illuminate\Database\QueryException $error) {
                $result->blocked = $error->getCode() === '55P03';
            } finally {
                $connection->rollBack();
            }
        });
    }

    #[Test]
    public function editing_holds_the_quarter_lock_against_an_independent_publisher(): void
    {
        [$classroom, $student, $book, $assessment] = $this->fixture();
        $contention = (object) ['observed' => false, 'blocked' => false];
        $this->observeContention($book->id, $contention);
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $student->id, 'score' => 85]]])->assertRedirect();
        $this->assertTrue($contention->observed, 'HTTP score action must acquire the quarter lock.');
        $this->assertTrue($contention->blocked, 'Independent publisher cannot enter while score edit holds lock.');
        $publication = app(QuarterGradebooks::class)->publish($book);
        $this->assertSame('85.00', $publication->snapshot['results'][$student->id]['grade']);
    }

    #[Test]
    public function quiz_import_holds_the_same_quarter_lock_as_editing_and_publication(): void
    {
        [$classroom, $student, $book] = $this->fixture();
        $quiz = \App\Models\Quiz::create(['class_id' => $classroom->id, 'created_by' => auth()->id(), 'title' => 'Lock quiz',
            'duration_minutes' => 5, 'published_at' => now(), 'questions' => [['prompt' => 'A?', 'choices' => ['A', 'B'], 'correct' => 0]]]);
        \App\Models\QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $student->id, 'started_at' => now()->subMinute(),
            'deadline_at' => now()->addMinutes(4), 'submitted_at' => now(), 'answers' => [], 'score' => 0, 'released_at' => now(), 'released_by' => auth()->id()]);
        $contention = (object) ['observed' => false, 'blocked' => false];
        $this->observeContention($book->id, $contention);
        $this->post(route('quizzes.transfer.import', $quiz), ['quarter_gradebook_id' => $book->id])->assertOk();
        $this->assertTrue($contention->observed);
        $this->assertTrue($contention->blocked, 'Independent publication/editor must wait for quiz import.');
        $publication = app(QuarterGradebooks::class)->publish($book);
        $this->post(route('quizzes.transfer.import', $quiz), ['quarter_gradebook_id' => $book->id])->assertStatus(422);
        $this->assertSame('50.00', $publication->fresh()->snapshot['results'][$student->id]['grade']);
    }

    #[Test]
    public function publication_holds_the_same_lock_and_late_web_api_edits_cannot_change_snapshot(): void
    {
        [$classroom, $student, $book, $assessment] = $this->fixture();
        $contention = (object) ['observed' => false, 'blocked' => false];
        $this->observeContention($book->id, $contention);
        $this->post(route('quarters.publish', $book))->assertRedirect();
        $this->assertTrue($contention->observed);
        $this->assertTrue($contention->blocked, 'Independent editor cannot enter during publication.');
        $payload = ['grades' => [['student_id' => $student->id, 'score' => 99]]];
        $this->post(route('quarters.scores', $assessment), $payload)->assertStatus(422);
        $this->post(route('teacher.assessments.scores', $assessment), $payload)->assertStatus(422);
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment->id}/scores", $payload)->assertStatus(422);
        $this->assertSame('50.00', $book->publication->snapshot['results'][$student->id]['grade']);
        $this->assertSame(50, $assessment->grades()->first()->score);
    }
}
