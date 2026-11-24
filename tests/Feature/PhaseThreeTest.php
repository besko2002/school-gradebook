<?php

namespace Tests\Feature;

use App\Actions\{QuarterCalculation, QuarterGradebooks};
use App\Models\{Assessment, Classroom, Enrollment, Grade, Quarter, QuarterGradebook, QuarterPublication, SchoolYear, Semester, SemesterPublication, User};
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhaseThreeTest extends TestCase
{
    protected function setupBook(): array
    {
        $teacher = $this->signInAsTeacher();
        $student = User::factory()->student()->create(['name' => 'Own Learner']);
        $year = SchoolYear::create(['name' => '2030-2031']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Semester A']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Quarter A']);
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id, 'semester_id' => $semester->id]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);
        $book = app(QuarterGradebooks::class)->open($classroom, $quarter);
        return [$classroom, $teacher, $student, $book, $semester];
    }

    protected function assessment(QuarterGradebook $book, User $student, ?int $score = 80, string $category = 'general', int $max = 100): Assessment
    {
        $assessment = app(QuarterGradebooks::class)->assessment($book, ['title' => 'Quarter '.$category, 'max_score' => $max, 'category' => $category]);
        if ($score !== null) $assessment->grades()->where('student_id', $student->id)->update(['score' => $score]);
        return $assessment;
    }

    #[Test]
    public function quarter_must_belong_to_class_semester_and_unresolved_classes_stay_historical(): void
    {
        [$classroom, , , $book, $semester] = $this->setupBook();
        $other = Semester::create(['school_year_id' => $semester->school_year_id, 'name' => 'Other']);
        $quarter = Quarter::create(['semester_id' => $other->id, 'name' => 'Wrong quarter']);
        $this->post(route('quarters.open', $classroom), ['quarter_id' => $quarter->id])->assertStatus(422);
        $classroom->update(['semester_id' => null]);
        $this->post(route('quarters.open', $classroom), ['quarter_id' => $book->quarter_id])->assertStatus(422);
        $this->get(route('quarters.index', $classroom))->assertOk()->assertSee('Historical grades remain available.');
        $this->assertDatabaseCount('quarter_gradebooks', 1);
    }

    #[Test]
    public function teacher_can_manage_assessments_weights_and_nullable_scores(): void
    {
        [$classroom, , $student, $book] = $this->setupBook();
        $this->get(route('quarters.index', $classroom))->assertOk();
        $this->post(route('quarters.open', $classroom), ['quarter_id' => $book->quarter_id])->assertRedirect(route('quarters.show', $book));
        $this->post(route('quarters.weights', $book), ['weights' => ['general' => 40, 'quiz' => 60, 'project' => 0, 'exam' => 0]])->assertRedirect();
        $this->post(route('quarters.assessments', $book), ['title' => 'Quarter quiz', 'max_score' => 10, 'category' => 'quiz'])->assertRedirect();
        $assessment = $book->assessments()->firstOrFail();
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $student->id, 'score' => 0]]])->assertRedirect();
        $this->assertSame(0, $assessment->grades()->first()->score);
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $student->id, 'score' => null]]])->assertRedirect();
        $this->assertNull($assessment->grades()->first()->score);
        $this->get(route('quarters.show', $book))->assertOk()->assertSee('1 ungraded');
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $student->id, 'score' => 11]]])->assertStatus(422);
    }

    #[Test]
    public function weights_must_be_complete_nonnegative_whole_percentages_totaling_one_hundred(): void
    {
        [, , , $book] = $this->setupBook();
        $this->post(route('quarters.weights', $book), ['weights' => ['general' => 30, 'quiz' => 30, 'project' => 0, 'exam' => 0]])->assertStatus(422);
        $this->post(route('quarters.weights', $book), ['weights' => ['general' => -1, 'quiz' => 101, 'project' => 0, 'exam' => 0]])->assertSessionHasErrors();
        $this->post(route('quarters.weights', $book), ['weights' => ['general' => 100]])->assertSessionHasErrors();
        $this->assertSame(100, $book->fresh()->weights['general']);
    }

    #[Test]
    public function weighted_calculation_uses_points_ratios_and_rounds_only_final_total(): void
    {
        [, , $student, $book] = $this->setupBook();
        app(QuarterGradebooks::class)->weights($book, ['general' => 25, 'quiz' => 75, 'project' => 0, 'exam' => 0]);
        $this->assessment($book, $student, 1, 'general', 3);
        $this->assessment($book, $student, 1, 'quiz', 2);
        $this->assessment($book, $student, 1, 'quiz', 4);
        $publication = app(QuarterGradebooks::class)->publish($book);
        $result = $publication->snapshot['results'][$student->id];
        $this->assertSame('33.33', $result['grade']);
        $this->assertSame(2, $result['categories']['quiz']['earned']);
        $this->assertSame(6, $result['categories']['quiz']['possible']);
        $this->assertSame('25.0000000000000000', $result['categories']['quiz']['contribution']);
        $this->assertSame('66.67', QuarterCalculation::rounded('66.6650000000000000'));
        $this->assertSame('66.66', QuarterCalculation::rounded('66.6649999999999999'));
    }

    #[Test]
    public function missing_scores_block_publication_but_zero_is_published(): void
    {
        [, , $student, $book] = $this->setupBook();
        $assessment = $this->assessment($book, $student, null);
        $this->post(route('quarters.publish', $book))->assertStatus(422);
        $this->assertDatabaseCount('quarter_publications', 0);
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $student->id, 'score' => 0]]])->assertRedirect();
        $this->post(route('quarters.publish', $book))->assertRedirect();
        $this->assertSame('0.00', QuarterPublication::first()->snapshot['results'][$student->id]['grade']);
        $this->assertSame('published', $assessment->fresh()->status);
    }

    #[Test]
    public function empty_categories_and_zero_weight_assessments_follow_explicit_policy(): void
    {
        [, , $student, $book] = $this->setupBook();
        $this->assessment($book, $student);
        app(QuarterGradebooks::class)->weights($book, ['general' => 50, 'quiz' => 50, 'project' => 0, 'exam' => 0]);
        $this->post(route('quarters.publish', $book))->assertStatus(422);
        app(QuarterGradebooks::class)->weights($book, ['general' => 100, 'quiz' => 0, 'project' => 0, 'exam' => 0]);
        $zeroWeight = $this->assessment($book, $student, null, 'quiz');
        $this->post(route('quarters.publish', $book))->assertStatus(422);
        $zeroWeight->grades()->update(['score' => 0]);
        $this->post(route('quarters.publish', $book))->assertRedirect();
        $this->assertSame('80.00', QuarterPublication::first()->snapshot['results'][$student->id]['grade']);
    }

    #[Test]
    public function empty_or_changed_rosters_block_publication_until_synced_and_scored(): void
    {
        [$classroom, , $student, $book] = $this->setupBook();
        $this->post(route('quarters.publish', $book))->assertStatus(422);
        $assessment = $this->assessment($book, $student);
        $new = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $new->id, 'status' => 'active']);
        $this->post(route('quarters.publish', $book))->assertStatus(422);
        $this->post(route('quarters.roster', $book))->assertRedirect();
        $this->assertSame(80, $assessment->grades()->where('student_id', $student->id)->first()->score);
        $this->post(route('quarters.publish', $book))->assertStatus(422);
        $this->post(route('quarters.scores', $assessment), ['grades' => [['student_id' => $new->id, 'score' => 90]]]);
        $this->post(route('quarters.publish', $book))->assertRedirect();
        $this->assertCount(2, QuarterPublication::first()->snapshot['results']);
    }

    #[Test]
    public function publication_is_idempotent_and_all_score_and_policy_paths_freeze(): void
    {
        [$classroom, , $student, $book] = $this->setupBook();
        $assessment = $this->assessment($book, $student);
        $this->post(route('teacher.assessments.publish', $assessment))->assertStatus(422);
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment->id}/publish")->assertStatus(422);
        $this->post(route('quarters.publish', $book))->assertRedirect();
        $snapshot = QuarterPublication::first()->getAttributes();
        $this->post(route('quarters.publish', $book))->assertRedirect();
        $this->assertSame($snapshot, QuarterPublication::first()->getAttributes());
        $payload = ['grades' => [['student_id' => $student->id, 'score' => 99]]];
        $this->post(route('quarters.scores', $assessment), $payload)->assertStatus(422);
        $this->post(route('teacher.assessments.scores', $assessment), $payload)->assertStatus(422);
        $this->postJson("/api/classrooms/{$classroom->id}/assessments/{$assessment->id}/scores", $payload)->assertStatus(422);
        $this->post(route('quarters.weights', $book), ['weights' => ['general' => 100, 'quiz' => 0, 'project' => 0, 'exam' => 0]])->assertStatus(422);
        $this->post(route('quarters.roster', $book))->assertStatus(422);
        $this->post(route('quarters.assessments', $book), ['title' => 'Late item', 'max_score' => 10, 'category' => 'general'])->assertStatus(422);
        $this->assertSame(80, $assessment->grades()->first()->score);
    }

    #[Test]
    public function reassignment_revokes_old_teacher_and_keeps_original_publication_metadata(): void
    {
        [$classroom, $teacher, $student, $book] = $this->setupBook();
        $this->assessment($book, $student);
        $publication = app(QuarterGradebooks::class)->publish($book);
        $replacement = User::factory()->teacher()->create();
        $classroom->update(['teacher_id' => $replacement->id]);
        $this->get(route('quarters.show', $book))->assertForbidden();
        $this->post(route('quarters.publish', $book))->assertForbidden();
        $this->post(route('semester.publish', $classroom))->assertForbidden();
        $this->get(route('quarters.report', $publication))->assertForbidden();
        $this->actingAs($replacement)->post(route('quarters.publish', $book))->assertRedirect();
        $this->get(route('quarters.report', $publication))->assertOk();
        $this->assertSame($teacher->id, $publication->fresh()->published_by);
    }

    #[Test]
    public function students_cannot_view_draft_gradebooks_or_other_students_reports(): void
    {
        [$classroom, , $student, $book] = $this->setupBook();
        $classmate = User::factory()->student()->create(['name' => 'Private Classmate']);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $classmate->id, 'status' => 'active']);
        app(QuarterGradebooks::class)->syncRoster($book);
        $assessment = $this->assessment($book->fresh(), $student);
        $this->actingAs($student)->get(route('quarters.show', $book))->assertForbidden();
        $this->get(route('student.reports'))->assertOk()->assertSee('No published quarter grades yet.');
        $this->getJson("/api/assessments/{$assessment->id}")->assertForbidden();
        $this->post(route('quarters.publish', $book))->assertForbidden();
        $this->actingAs($classroom->teacher);
        $assessment->grades()->where('student_id', $classmate->id)->update(['score' => 20]);
        $publication = app(QuarterGradebooks::class)->publish($book);
        $this->actingAs($student)->get(route('quarters.report', $publication))->assertOk()->assertSee('Own Learner')->assertDontSee('Private Classmate')->assertSee('80.00%');
        $this->getJson("/api/assessments/{$assessment->id}")->assertOk()->assertJsonCount(1, 'grades');
        $outsider = User::factory()->student()->create();
        $this->actingAs($outsider)->get(route('quarters.report', $publication))->assertForbidden();
        $this->get(route('student.reports'))->assertDontSee($classroom->name);
    }

    #[Test]
    public function semester_requires_every_quarter_and_averages_unrounded_totals(): void
    {
        [$classroom, , $student, $book, $semester] = $this->setupBook();
        $next = Quarter::create(['semester_id' => $semester->id, 'name' => 'Quarter B']);
        $this->assessment($book, $student, 2, 'general', 3);
        app(QuarterGradebooks::class)->publish($book);
        $this->post(route('semester.publish', $classroom))->assertStatus(422);
        $second = app(QuarterGradebooks::class)->open($classroom, $next);
        $this->assessment($second, $student, 1, 'general', 3);
        app(QuarterGradebooks::class)->publish($second);
        $this->post(route('semester.publish', $classroom))->assertRedirect();
        $report = SemesterPublication::firstOrFail();
        $this->assertSame('50.00', $report->snapshot['results'][$student->id]['grade']);
        $this->assertCount(2, $report->snapshot['results'][$student->id]['quarters']);
        $before = $report->getAttributes();
        $this->post(route('semester.publish', $classroom))->assertRedirect(route('semester.report', $report));
        $this->assertSame($before, $report->fresh()->getAttributes());
        $this->actingAs($student)->get(route('semester.report', $report))->assertOk()->assertSee('Semester grade: 50.00%');
        $this->get(route('student.reports'))->assertSee('View semester report card');
        $this->post(route('semester.publish', $classroom))->assertForbidden();
    }

    #[Test]
    public function different_quarter_rosters_cannot_silently_average_missing_quarters(): void
    {
        [$classroom, , $student, $book, $semester] = $this->setupBook();
        $this->assessment($book, $student);
        app(QuarterGradebooks::class)->publish($book);
        $new = User::factory()->student()->create();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $new->id, 'status' => 'active']);
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Quarter B']);
        $second = app(QuarterGradebooks::class)->open($classroom, $quarter);
        $assessment = $this->assessment($second, $student);
        $assessment->grades()->where('student_id', $new->id)->update(['score' => 90]);
        app(QuarterGradebooks::class)->publish($second);
        $this->post(route('semester.publish', $classroom))->assertStatus(422);
        $this->assertDatabaseCount('semester_publications', 0);
    }

    #[Test]
    public function snapshots_retain_own_published_history_when_enrollment_ends_and_names_change(): void
    {
        [$classroom, , $student, $book] = $this->setupBook();
        $this->assessment($book, $student);
        $publication = app(QuarterGradebooks::class)->publish($book);
        $report = app(QuarterGradebooks::class)->semester($classroom);
        $classroom->update(['name' => 'Renamed live class']);
        $student->update(['name' => 'Renamed student']);
        Enrollment::where('student_id', $student->id)->update(['status' => 'dropped']);
        $this->actingAs($student)->get(route('quarters.report', $publication))->assertOk()->assertSee('Own Learner')->assertDontSee('Renamed live class');
        $this->get(route('semester.report', $report))->assertOk()->assertSee('Own Learner · Semester grade: 80.00%');
    }

    #[Test]
    public function database_rejects_mutation_of_published_snapshots(): void
    {
        [$classroom, , $student, $book] = $this->setupBook();
        $this->assessment($book, $student);
        $publication = app(QuarterGradebooks::class)->publish($book);
        app(QuarterGradebooks::class)->semester($classroom);
        foreach (['quarter_publications', 'semester_publications'] as $table) {
            foreach (['update', 'delete'] as $operation) {
                try {
                    DB::transaction(function () use ($table, $operation) {
                        if ($operation === 'update') DB::table($table)->update(['snapshot' => '{}']);
                        else DB::table($table)->delete();
                    });
                    $this->fail('Snapshot mutation must fail.');
                } catch (\Illuminate\Database\QueryException $e) {
                    $this->assertStringContainsString('immutable', $e->getMessage());
                }
            }
        }
        $this->assertSame('80.00', $publication->fresh()->snapshot['results'][$student->id]['grade']);
    }

    #[Test]
    public function draft_assessment_details_can_change_without_invalidating_recorded_scores(): void
    {
        [, , $student, $book] = $this->setupBook();
        $assessment = $this->assessment($book, $student, 80);
        $data = ['title' => 'Revised item', 'category' => 'general', 'max_score' => 50];
        $this->put(route('quarters.assessments.update', $assessment), $data)->assertStatus(422);
        $data['max_score'] = 120;
        $this->put(route('quarters.assessments.update', $assessment), $data)->assertRedirect();
        $this->assertSame(120, $assessment->fresh()->max_score);
        $this->assertSame(80, $assessment->grades()->first()->score);
        app(QuarterGradebooks::class)->publish($book);
        $this->put(route('quarters.assessments.update', $assessment), $data)->assertStatus(422);
    }

    #[Test]
    public function legacy_assessments_stay_unassigned_accessible_and_out_of_weighted_results(): void
    {
        [$classroom, $teacher, $student, $book] = $this->setupBook();
        $legacy = Assessment::factory()->create(['class_id' => $classroom->id, 'teacher_id' => $teacher->id, 'title' => 'Historical exam', 'status' => 'published', 'max_score' => 100, 'published_by' => $teacher->id]);
        Grade::create(['assessment_id' => $legacy->id, 'student_id' => $student->id, 'score' => 97]);
        $this->assessment($book, $student, 40);
        $publication = app(QuarterGradebooks::class)->publish($book);
        $this->assertNull($legacy->fresh()->quarter_gradebook_id);
        $this->assertSame('40.00', $publication->snapshot['results'][$student->id]['grade']);
        $this->actingAs($student)->get(route('student.classes.show', $classroom))->assertOk()->assertSee('Historical exam')->assertSee('97 / 100')->assertDontSee('Quarter general');
        $this->get(route('quarters.report', $publication))->assertDontSee('Historical exam');
    }
}
