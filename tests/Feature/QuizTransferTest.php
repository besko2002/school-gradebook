<?php

namespace Tests\Feature;

use App\Actions\QuarterGradebooks;
use App\Models\{Assessment, Classroom, Enrollment, Grade, Quarter, QuarterGradebook, Quiz, QuizAttempt, SchoolYear, Semester, User};
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QuizTransferTest extends TestCase
{
    private function fixture(): array
    {
        $teacher = $this->signInAsTeacher();
        $year = SchoolYear::create(['name' => 'Transfer year']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Transfer semester']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id, 'semester_id' => $semester->id]);
        $zero = User::factory()->student()->create(['name' => 'Zero Student']);
        $unreleased = User::factory()->student()->create(['name' => 'Unreleased Student']);
        $missing = User::factory()->student()->create(['name' => 'Missing Student']);
        $outside = User::factory()->student()->create(['name' => 'Former Student']);
        foreach ([$zero, $unreleased, $missing] as $student) Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        $book = app(QuarterGradebooks::class)->open($classroom, $quarter);
        $quiz = Quiz::create(['class_id' => $classroom->id, 'created_by' => $teacher->id, 'title' => 'Transfer quiz',
            'duration_minutes' => 5, 'published_at' => now(), 'questions' => [
                ['prompt' => 'First?', 'choices' => ['A', 'B'], 'correct' => 0],
                ['prompt' => 'Second?', 'choices' => ['A', 'B'], 'correct' => 1],
            ]]);
        $attempt = $this->createQuizAttempt($quiz, $zero, 0, true);
        $pending = $this->createQuizAttempt($quiz, $unreleased, 1, false);
        $this->createQuizAttempt($quiz, $outside, 2, true);
        return compact('teacher', 'classroom', 'semester', 'quarter', 'book', 'quiz', 'zero', 'unreleased', 'missing', 'outside', 'attempt', 'pending');
    }

    private function createQuizAttempt(Quiz $quiz, User $student, int $score, bool $released): QuizAttempt
    {
        return QuizAttempt::create(['quiz_id' => $quiz->id, 'student_id' => $student->id,
            'started_at' => now()->subMinutes(3), 'deadline_at' => now()->addMinutes(2),
            'submitted_at' => now()->subMinute(), 'answers' => [], 'score' => $score,
            'released_at' => $released ? now() : null, 'released_by' => $released ? auth()->id() : null]);
    }

    private function import(Quiz $quiz, QuarterGradebook $book)
    {
        return $this->post(route('quizzes.transfer.import', $quiz), ['quarter_gradebook_id' => $book->id]);
    }

    #[Test]
    public function preview_is_read_only_and_only_released_roster_scores_are_eligible(): void
    {
        extract($this->fixture());
        $this->get(route('quizzes.transfer.preview', $quiz))->assertOk()->assertSee('Choose a draft quarter');
        $this->get(route('quizzes.transfer.preview', ['quiz' => $quiz, 'quarter_gradebook_id' => $book->id]))
            ->assertOk()->assertSee('Would import')->assertSee('0 / 2')->assertSee('Attempt not released')
            ->assertSee('No attempt')->assertSee('Not on assessment roster')->assertDontSee('1 / 2');
        $this->assertDatabaseCount('assessments', 0);
        $this->assertDatabaseCount('grades', 0);
    }

    #[Test]
    public function zero_eligible_import_does_not_create_or_link_an_assessment_and_a_later_release_can_import(): void
    {
        extract($this->fixture());
        $previewUrl = route('quizzes.transfer.preview', ['quiz' => $quiz, 'quarter_gradebook_id' => $book->id]);
        $this->get($previewUrl)->assertOk()->assertSee('Would import');

        // The preview can go stale: the import must recheck current eligibility.
        $attempt->update(['released_at' => null, 'released_by' => null]);
        $this->get($previewUrl)->assertOk()->assertSee('0 ready to import')->assertSee('Attempt not released');
        $this->import($quiz, $book)->assertOk()
            ->assertSee('0 imported')->assertSee('Attempt not released')->assertSee('No attempt')
            ->assertSee('Not on assessment roster')->assertSee('No assessment was created')
            ->assertDontSee('A linked assessment will be created only after confirmation.');
        $this->assertDatabaseCount('assessments', 0);
        $this->assertDatabaseCount('grades', 0);
        $this->assertDatabaseMissing('assessments', ['source_quiz_id' => $quiz->id]);

        // A later release makes the same first import eligible and creates the link once.
        $this->post(route('attempts.release', $attempt))->assertRedirect();
        $this->import($quiz, $book)->assertOk()->assertSee('1 imported')->assertSee('Imported');
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->firstOrFail();
        $this->assertSame($book->id, $assessment->quarter_gradebook_id);
        $grade = $assessment->grades()->where('student_id', $zero->id)->firstOrFail();
        $this->assertSame(0, $grade->score);
        $this->assertSame($attempt->id, $grade->imported_quiz_attempt_id);
        $this->assertSame($teacher->id, $grade->quiz_imported_by);
    }

    #[Test]
    public function import_creates_one_linked_quiz_assessment_and_imports_zero_without_filling_unreleased_or_missing_rows(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk()->assertSee('1 imported')->assertSee('3 skipped')->assertSee('Imported');
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->firstOrFail();
        $this->assertSame('quiz', $assessment->category);
        $this->assertSame(2, $assessment->max_score);
        $this->assertSame($book->id, $assessment->quarter_gradebook_id);
        $grade = $assessment->grades()->where('student_id', $zero->id)->first();
        $this->assertSame(0, $grade->score);
        $this->assertSame($attempt->id, $grade->imported_quiz_attempt_id);
        $this->assertSame($teacher->id, $grade->quiz_imported_by);
        $this->assertNotNull($grade->quiz_imported_at);
        $this->assertNull($grade->manual_score_at);
        $this->assertNull($assessment->grades()->where('student_id', $unreleased->id)->first()->score);
        $this->assertNull($assessment->grades()->where('student_id', $missing->id)->first()->score);
        $this->assertDatabaseMissing('grades', ['assessment_id' => $assessment->id, 'student_id' => $outside->id]);
        $this->assertDatabaseCount('grades', 3);
    }

    #[Test]
    public function duplicate_imports_reuse_assessment_and_leave_imported_values_and_provenance_unchanged(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk();
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->firstOrFail();
        $original = $assessment->grades()->where('student_id', $zero->id)->first()->getAttributes();
        $this->import($quiz, $book)->assertOk()->assertSee('0 imported')->assertSee('Already imported');
        $this->assertSame($original, $assessment->grades()->where('student_id', $zero->id)->first()->getAttributes());
        $this->assertDatabaseCount('assessments', 1);
        $this->assertDatabaseCount('grades', 3);
        $secondQuarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q2']);
        $otherBook = app(QuarterGradebooks::class)->open($classroom, $secondQuarter);
        $this->import($quiz, $otherBook)->assertStatus(422);
        $this->assertDatabaseCount('assessments', 1);
    }

    #[Test]
    public function newly_released_attempts_fill_only_untouched_blanks_on_reimport(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk();
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->first();
        // The normal score form submits blank rows too; unchanged blanks are not manual edits.
        $this->post(route('quarters.scores', $assessment), ['grades' => [
            ['student_id' => $zero->id, 'score' => 0], ['student_id' => $unreleased->id, 'score' => null],
        ]])->assertRedirect();
        $this->assertNull($assessment->grades()->where('student_id', $unreleased->id)->first()->manual_score_at);
        $this->post(route('attempts.release', $pending))->assertRedirect();
        $this->import($quiz, $book)->assertOk()->assertSee('1 imported')->assertSee('Already imported');
        $this->assertSame(1, $assessment->grades()->where('student_id', $unreleased->id)->first()->score);
    }

    #[Test]
    public function manual_changes_and_manual_clearing_survive_all_reimports(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk();
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->first();
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $zero->id, 'score' => 1]]])->assertRedirect();
        $this->import($quiz, $book)->assertOk()->assertSee('Manual edit preserved');
        $this->assertSame(1, $assessment->grades()->where('student_id', $zero->id)->first()->score);
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $zero->id, 'score' => null]]])->assertRedirect();
        $this->import($quiz, $book)->assertOk()->assertSee('Manual edit preserved');
        $grade = $assessment->grades()->where('student_id', $zero->id)->first();
        $this->assertNull($grade->score);
        $this->assertNotNull($grade->manual_score_at);
        $this->assertSame($attempt->id, $grade->imported_quiz_attempt_id);
    }

    #[Test]
    public function legacy_web_and_api_manual_edits_are_preserved_and_preview_is_rechecked(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk();
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->first();
        $this->get(route('quizzes.transfer.preview', ['quiz' => $quiz, 'quarter_gradebook_id' => $book->id]))->assertOk();
        $this->post(route('teacher.assessments.scores', $assessment), ['grades' => [['student_id' => $unreleased->id, 'score' => 2]]])->assertRedirect();
        $this->post(route('attempts.release', $pending))->assertRedirect();
        $this->import($quiz, $book)->assertOk()->assertSee('Manual edit preserved');
        $this->assertSame(2, $assessment->grades()->where('student_id', $unreleased->id)->first()->score);
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment->id}/scores", ['grades' => [['student_id' => $zero->id, 'score' => 1]]])->assertOk();
        $this->import($quiz, $book)->assertOk();
        $this->assertSame(1, $assessment->grades()->where('student_id', $zero->id)->first()->score);
    }

    #[Test]
    public function unassigned_teachers_students_and_cross_class_targets_cannot_transfer(): void
    {
        extract($this->fixture());
        $otherClass = Classroom::factory()->create(['teacher_id' => $teacher->id, 'semester_id' => $semester->id]);
        $otherBook = app(QuarterGradebooks::class)->open($otherClass, $quarter);
        $this->import($quiz, $otherBook)->assertStatus(422);
        $this->get(route('quizzes.transfer.preview', ['quiz' => $quiz, 'quarter_gradebook_id' => $otherBook->id]))->assertStatus(422);
        $this->actingAs(User::factory()->teacher()->create());
        $this->import($quiz, $book)->assertForbidden();
        $this->get(route('quizzes.transfer.preview', $quiz))->assertForbidden();
        $this->actingAs($zero);
        $this->import($quiz, $book)->assertForbidden();
        $this->get(route('quizzes.transfer.preview', $quiz))->assertForbidden();
        $this->assertDatabaseCount('assessments', 0);
    }

    #[Test]
    public function draft_quizzes_and_wrong_semester_gradebooks_cannot_be_imported(): void
    {
        extract($this->fixture());
        $quiz->update(['published_at' => null]);
        $this->import($quiz, $book)->assertStatus(422);
        $quiz->update(['published_at' => now()]);
        $otherSemester = Semester::create(['school_year_id' => $semester->school_year_id, 'name' => 'Wrong']);
        $classroom->update(['semester_id' => $otherSemester->id]);
        $this->import($quiz, $book)->assertStatus(422);
        $this->assertDatabaseCount('assessments', 0);
    }

    #[Test]
    public function source_quiz_category_and_maximum_cannot_be_changed_but_title_can(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk();
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->first();
        $data = ['title' => 'Teacher chosen title', 'max_score' => 2, 'category' => 'quiz'];
        $this->put(route('quarters.assessments.update', $assessment), [...$data, 'category' => 'general'])->assertStatus(422);
        $this->put(route('quarters.assessments.update', $assessment), [...$data, 'max_score' => 100])->assertStatus(422);
        $this->put(route('quarters.assessments.update', $assessment), $data)->assertRedirect();
        $this->import($quiz, $book)->assertOk();
        $this->assertSame('Teacher chosen title', $assessment->fresh()->title);
        $this->assertSame(2, $assessment->fresh()->max_score);
    }

    #[Test]
    public function published_quarters_and_semester_cards_are_untouched_by_reimport(): void
    {
        extract($this->fixture());
        $this->import($quiz, $book)->assertOk();
        $assessment = Assessment::where('source_quiz_id', $quiz->id)->first();
        $this->post(route('quarters.scores', $assessment), ['grades' => [
            ['student_id' => $unreleased->id, 'score' => 1], ['student_id' => $missing->id, 'score' => 2],
        ]]);
        app(QuarterGradebooks::class)->weights($book, ['general' => 0, 'quiz' => 100, 'project' => 0, 'exam' => 0]);
        $publication = app(QuarterGradebooks::class)->publish($book);
        $report = app(QuarterGradebooks::class)->semester($classroom);
        $snapshot = $publication->fresh()->getAttributes();
        $reportSnapshot = $report->fresh()->getAttributes();
        $this->import($quiz, $book)->assertStatus(422);
        $this->get(route('quizzes.transfer.preview', ['quiz' => $quiz, 'quarter_gradebook_id' => $book->id]))->assertStatus(422);
        $this->assertSame($snapshot, $publication->fresh()->getAttributes());
        $this->assertSame($reportSnapshot, $report->fresh()->getAttributes());
        $this->assertSame('0.00', $publication->snapshot['results'][$zero->id]['grade']);
        $this->assertSame(0, $assessment->grades()->where('student_id', $zero->id)->first()->score);
    }

    #[Test]
    public function empty_rosters_are_rejected_without_creating_an_assessment_and_reassignment_is_rechecked(): void
    {
        extract($this->fixture());
        $book->update(['roster' => []]);
        $this->import($quiz, $book)->assertStatus(422);
        $this->assertDatabaseCount('assessments', 0);
        $book->update(['roster' => [$zero->id]]);
        $classroom->update(['teacher_id' => User::factory()->teacher()->create()->id]);
        $this->import($quiz, $book)->assertForbidden();
    }
}
