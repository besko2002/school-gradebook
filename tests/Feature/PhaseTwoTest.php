<?php

namespace Tests\Feature;

use App\Models\{Classroom, Enrollment, Lesson, Quiz, QuizAttempt, SchoolYear, Section, Semester, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

class PhaseTwoTest extends TestCase
{
    private function classroom(): array
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        return [$classroom, $teacher, $student];
    }

    private function quiz(Classroom $classroom, bool $published = true): Quiz
    {
        return Quiz::create([
            'class_id' => $classroom->id, 'created_by' => $classroom->teacher_id,
            'title' => 'Cell quiz', 'duration_minutes' => 5,
            'questions' => [
                ['prompt' => 'Which stores DNA?', 'choices' => ['Nucleus', 'Membrane'], 'correct' => 0],
                ['prompt' => 'Which is a plant?', 'choices' => ['Cat', 'Fern'], 'correct' => 1],
            ], 'published_at' => $published ? now() : null,
        ]);
    }

    private function start(Quiz $quiz, User $student): QuizAttempt
    {
        $this->actingAs($student)->post(route('quizzes.start', $quiz))->assertRedirect();
        return QuizAttempt::where('quiz_id', $quiz->id)->where('student_id', $student->id)->firstOrFail();
    }

    #[Test]
    public function school_managed_classes_use_ids_and_require_a_matching_section(): void
    {
        $this->signInAsAdmin();
        $year = SchoolYear::create(['name' => '2028']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Fall']);
        $other = Semester::create(['school_year_id' => $year->id, 'name' => 'Spring']);
        $section = Section::create(['name' => 'A', 'semester_id' => $semester->id]);
        $this->post(route('admin.classes.store'), [
            'name' => 'Wrong', 'semester_id' => $other->id, 'section_id' => $section->id,
        ])->assertSessionHasErrors('section_id');
        $this->post(route('admin.classes.store'), [
            'name' => 'Right', 'code' => 'ID-101', 'semester_id' => $semester->id, 'section_id' => $section->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('classes', ['code' => 'ID-101', 'semester_id' => $semester->id, 'semester' => 'Fall']);
        $classroom = Classroom::where('code', 'ID-101')->firstOrFail();
        $this->post(route('admin.classes.semester', $classroom), [
            'semester_id' => $other->id, 'section_id' => $section->id,
        ])->assertSessionHasErrors('section_id');
        $this->post(route('admin.classes.semester', $classroom), ['semester_id' => $other->id])->assertRedirect();
        $this->assertSame($other->id, $classroom->fresh()->semester_id);
        $this->assertNull($classroom->fresh()->section_id);
    }

    #[Test]
    public function migration_backfills_only_unambiguous_semesters_and_keeps_legacy_labels(): void
    {
        $year = SchoolYear::create(['name' => '2028']);
        $otherYear = SchoolYear::create(['name' => '2029']);
        $fall = Semester::create(['school_year_id' => $year->id, 'name' => 'Fall']);
        Semester::create(['school_year_id' => $otherYear->id, 'name' => 'Fall']);
        $spring = Semester::create(['school_year_id' => $year->id, 'name' => 'Spring']);
        $section = Section::create(['name' => 'A', 'semester_id' => $fall->id]);
        $ambiguous = Classroom::factory()->create(['semester' => 'Fall']);
        $resolved = Classroom::factory()->create(['semester' => 'Fall', 'section_id' => $section->id]);
        $unique = Classroom::factory()->create(['semester' => 'Spring']);
        $unknown = Classroom::factory()->create(['semester' => 'Historic term']);
        $migration = require database_path('migrations/2026_11_23_000001_add_semester_id_to_classes.php');
        $migration->down();
        $migration->up();
        $this->assertNull($ambiguous->fresh()->semester_id);
        $this->assertSame('Fall', $ambiguous->fresh()->semester);
        $this->assertSame($fall->id, $resolved->fresh()->semester_id);
        $this->assertSame($spring->id, $unique->fresh()->semester_id);
        $this->assertNull($unknown->fresh()->semester_id);
        $this->assertSame('Historic term', $unknown->fresh()->semester);
    }

    #[Test]
    public function ambiguous_legacy_labels_cannot_create_school_managed_classes(): void
    {
        $this->signInAsAdmin();
        foreach (['2028', '2029'] as $name) {
            $year = SchoolYear::create(['name' => $name]);
            Semester::create(['school_year_id' => $year->id, 'name' => 'Fall']);
        }
        $this->post(route('admin.classes.store'), ['name' => 'Ambiguous', 'semester' => 'Fall'])
            ->assertSessionHasErrors('semester_id');
        $this->assertDatabaseMissing('classes', ['name' => 'Ambiguous']);
    }

    #[Test]
    public function teacher_can_author_edit_publish_and_student_complete_a_lesson_once(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $this->actingAs($teacher)->get(route('lessons.create', $classroom))->assertOk();
        $this->post(route('lessons.store', $classroom), ['title' => 'Cells', 'body' => 'Cell structure'])->assertRedirect();
        $lesson = Lesson::firstOrFail();
        $this->get(route('lessons.edit', $lesson))->assertOk();
        $this->put(route('lessons.update', $lesson), ['title' => 'Cells updated', 'body' => '<script>bad()</script>'])->assertRedirect();
        $this->post(route('lessons.publish', $lesson))->assertRedirect();
        $this->actingAs($student)->get(route('lessons.show', $lesson))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>bad()', false);
        $this->post(route('lessons.complete', $lesson))->assertRedirect();
        $this->post(route('lessons.complete', $lesson))->assertRedirect();
        $this->assertDatabaseCount('lesson_completions', 1);
        $this->get(route('learning.index', $classroom))->assertOk()->assertSee('Complete');
    }

    #[Test]
    public function lesson_drafts_and_private_files_require_published_class_access(): void
    {
        Storage::fake('materials');
        [$classroom, $teacher, $student] = $this->classroom();
        $this->actingAs($teacher)->post(route('lessons.store', $classroom), [
            'title' => 'Private draft', 'body' => 'Secret material',
            'attachment' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $lesson = Lesson::firstOrFail();
        Storage::disk('materials')->assertExists($lesson->attachment_path);
        $this->get(route('lessons.download', $lesson))->assertOk();
        $this->actingAs($student)->get(route('learning.index', $classroom))->assertOk()->assertDontSee('Private draft');
        $this->get(route('lessons.show', $lesson))->assertNotFound();
        $this->get(route('lessons.download', $lesson))->assertNotFound();
        $this->post(route('lessons.complete', $lesson))->assertNotFound();
        $this->actingAs($teacher)->post(route('lessons.publish', $lesson));
        $this->actingAs($student)->get(route('lessons.download', $lesson))->assertOk();
        $outsider = User::factory()->student()->create();
        $this->actingAs($outsider)->get(route('lessons.download', $lesson))->assertForbidden();
        $this->post(route('lessons.complete', $lesson))->assertForbidden();
        $this->get('/storage/'.$lesson->attachment_path)->assertNotFound();
        $this->get('/storage/materials/'.$lesson->attachment_path)->assertNotFound();
    }

    #[Test]
    public function current_teacher_assignment_controls_lessons_quizzes_and_release(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $lesson = Lesson::create(['class_id' => $classroom->id, 'created_by' => $teacher->id, 'title' => 'Cells', 'body' => 'Content']);
        $quiz = $this->quiz($classroom);
        $attempt = $this->start($quiz, $student);
        $this->post(route('attempts.submit', $attempt), ['answers' => [0 => 0]]);
        $replacement = User::factory()->teacher()->create();
        $classroom->update(['teacher_id' => $replacement->id]);
        $this->actingAs($teacher)->get(route('learning.index', $classroom))->assertForbidden();
        $this->put(route('lessons.update', $lesson), ['title' => 'Bad', 'body' => 'Bad'])->assertForbidden();
        $this->post(route('lessons.publish', $lesson))->assertForbidden();
        $this->get(route('quizzes.review', $quiz))->assertForbidden();
        $this->post(route('attempts.release', $attempt))->assertForbidden();
        $this->actingAs($replacement)->post(route('lessons.publish', $lesson))->assertRedirect();
        $this->get(route('quizzes.review', $quiz))->assertOk();
        $this->post(route('attempts.release', $attempt))->assertRedirect();
        $this->assertSame($teacher->id, $lesson->fresh()->created_by);
        $this->assertSame($replacement->id, $attempt->fresh()->released_by);
    }

    #[Test]
    public function teachers_can_publish_valid_multiple_choice_quizzes_but_not_edit_live_questions(): void
    {
        [$classroom, $teacher] = $this->classroom();
        $this->actingAs($teacher)->get(route('quizzes.create', $classroom))->assertOk();
        $data = ['title' => 'Quiz', 'duration_minutes' => 3, 'questions' => [
            ['prompt' => 'A?', 'choices' => ['Yes', 'No'], 'correct' => 0],
        ]];
        $this->post(route('quizzes.store', $classroom), $data)->assertRedirect();
        $quiz = Quiz::firstOrFail();
        $this->get(route('quizzes.edit', $quiz))->assertOk();
        $this->put(route('quizzes.update', $quiz), array_replace($data, ['duration_minutes' => 4]))->assertRedirect();
        $this->post(route('quizzes.publish', $quiz))->assertRedirect();
        $this->put(route('quizzes.update', $quiz), $data)->assertStatus(409);
        $this->assertSame(4, $quiz->fresh()->duration_minutes);
        $bad = $data;
        $bad['questions'][0]['correct'] = 5;
        $this->post(route('quizzes.store', $classroom), $bad)->assertSessionHasErrors('questions.0.correct');
    }

    #[Test]
    public function students_cannot_start_drafts_or_other_classes_quizzes_or_read_answer_keys(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $draft = $this->quiz($classroom, false);
        $this->actingAs($student)->get(route('learning.index', $classroom))->assertDontSee('Cell quiz');
        $this->post(route('quizzes.start', $draft))->assertNotFound();
        $quiz = $this->quiz($classroom);
        $outsider = User::factory()->student()->create();
        $this->actingAs($outsider)->post(route('quizzes.start', $quiz))->assertForbidden();
        $attempt = $this->start($quiz, $student);
        $this->get(route('attempts.show', $attempt))->assertOk()->assertSee('Which stores DNA?')->assertDontSee('correct')->assertDontSee('Your score');
        $this->get(route('quizzes.edit', $quiz))->assertForbidden();
        $this->get(route('quizzes.review', $quiz))->assertForbidden();
        $this->assertArrayNotHasKey('questions', $quiz->toArray());
        $this->assertArrayNotHasKey('score', $attempt->toArray());
    }

    #[Test]
    public function attempts_save_submit_idempotently_and_scores_stay_hidden_until_release(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $quiz = $this->quiz($classroom);
        $attempt = $this->start($quiz, $student);
        $deadline = $attempt->deadline_at;
        $this->post(route('quizzes.start', $quiz))->assertRedirect(route('attempts.show', $attempt));
        $this->assertDatabaseCount('quiz_attempts', 1);
        $this->assertTrue($deadline->equalTo($attempt->fresh()->deadline_at));
        $this->post(route('attempts.save', $attempt), ['answers' => [0 => 0]])->assertRedirect();
        $this->assertNull($attempt->fresh()->submitted_at);
        $this->post(route('attempts.submit', $attempt), ['answers' => [1 => 1]])->assertRedirect();
        $this->assertSame(2, $attempt->fresh()->score);
        $submitted = $attempt->fresh()->submitted_at;
        $this->post(route('attempts.submit', $attempt), ['answers' => [0 => 1, 1 => 0]])->assertRedirect();
        $this->post(route('attempts.save', $attempt), ['answers' => [0 => 1]])->assertRedirect();
        $this->assertSame(2, $attempt->fresh()->score);
        $this->assertTrue($submitted->equalTo($attempt->fresh()->submitted_at));
        $this->get(route('attempts.show', $attempt))->assertSee('Quiz submitted.')->assertSee('waiting for teacher release')->assertDontSee('Your score:');
        $this->actingAs($teacher)->get(route('quizzes.review', $quiz))->assertOk()->assertSee('2 / 2');
        $this->post(route('attempts.release', $attempt))->assertRedirect();
        $released = $attempt->fresh()->released_at;
        $this->post(route('attempts.release', $attempt))->assertRedirect();
        $this->assertTrue($released->equalTo($attempt->fresh()->released_at));
        $this->actingAs($student)->get(route('attempts.show', $attempt))->assertSee('Your score: 2 / 2')->assertDontSee('Correct answer:');
        $this->assertDatabaseCount('assessments', 0);
        $this->assertDatabaseCount('grades', 0);
    }

    #[Test]
    public function expired_attempts_score_only_previously_saved_answers_and_never_extend_deadline(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $quiz = $this->quiz($classroom);
        $attempt = $this->start($quiz, $student);
        $this->post(route('attempts.save', $attempt), ['answers' => [0 => 0]]);
        $this->travel(5)->minutes();
        $this->post(route('attempts.submit', $attempt), ['answers' => [0 => 1, 1 => 1]])->assertRedirect();
        $this->assertSame(1, $attempt->fresh()->score);
        $this->assertTrue($attempt->fresh()->submitted_at->equalTo($attempt->deadline_at));
        $this->post(route('quizzes.start', $quiz))->assertRedirect(route('attempts.show', $attempt));
        $this->assertDatabaseCount('quiz_attempts', 1);
        $this->get(route('attempts.show', $attempt))->assertSee('Quiz submitted.')->assertDontSee('Your score:');
    }

    #[Test]
    public function expired_attempts_are_finalized_when_viewed_or_reviewed(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $quiz = $this->quiz($classroom);
        $attempt = $this->start($quiz, $student);
        $this->travel(6)->minutes();
        $this->get(route('attempts.show', $attempt))->assertSee('Quiz submitted.');
        $this->assertSame(0, $attempt->fresh()->score);
        $second = $this->quiz($classroom);
        $next = $this->start($second, $student);
        $this->travel(6)->minutes();
        $this->actingAs($teacher)->get(route('quizzes.review', $second))->assertOk();
        $this->assertNotNull($next->fresh()->submitted_at);
    }

    #[Test]
    public function another_student_and_unenrolled_students_cannot_access_or_change_attempts(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $quiz = $this->quiz($classroom);
        $attempt = $this->start($quiz, $student);
        $other = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $other->id, 'status' => 'active']);
        $this->actingAs($other)->get(route('attempts.show', $attempt))->assertForbidden();
        $this->post(route('attempts.save', $attempt), ['answers' => [0 => 0]])->assertForbidden();
        $this->post(route('attempts.submit', $attempt))->assertForbidden();
        $this->post(route('attempts.release', $attempt))->assertForbidden();
        Enrollment::where('student_id', $student->id)->update(['status' => 'dropped']);
        $this->actingAs($student)->get(route('attempts.show', $attempt))->assertForbidden();
        $this->post(route('attempts.submit', $attempt))->assertForbidden();
    }

    #[Test]
    public function invalid_answers_are_rejected_and_live_attempts_cannot_be_released(): void
    {
        [$classroom, $teacher, $student] = $this->classroom();
        $quiz = $this->quiz($classroom);
        $attempt = $this->start($quiz, $student);
        $this->post(route('attempts.save', $attempt), ['answers' => [0 => 9]])->assertSessionHasErrors('answers.0');
        $this->post(route('attempts.save', $attempt), ['answers' => [9 => 0]])->assertStatus(422);
        $this->assertSame([], $attempt->fresh()->answers);
        $this->actingAs($teacher)->post(route('attempts.release', $attempt))->assertStatus(422);
        $this->assertNull($attempt->fresh()->released_at);
    }
}
