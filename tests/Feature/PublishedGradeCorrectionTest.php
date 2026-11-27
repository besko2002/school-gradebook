<?php

namespace Tests\Feature;

use App\Actions\{GuardianAccess, QuarterGradebooks};
use App\Models\{Assessment, Classroom, Enrollment, Grade, Guardian, GuardianStudentLink, Quarter, QuarterCorrectionRevision, QuarterPublication, SchoolYear, Semester, SemesterCorrectionRevision, SemesterPublication, User};
use App\Support\PublishedResults;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PublishedGradeCorrectionTest extends TestCase
{
    private function fixture(bool $withSemester = true): array
    {
        $teacher = $this->signInAsTeacher();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create(['name' => 'Corrected Learner', 'student_number' => fake()->unique()->numerify('S-#####')]);
        $classmate = User::factory()->student()->create(['name' => 'Classmate Learner', 'student_number' => fake()->unique()->numerify('S-#####')]);
        $year = SchoolYear::create(['name' => 'Correction year']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Correction semester']);
        $q1 = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);
        $q2 = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q2']);
        $classroom = Classroom::factory()->create([
            'name' => 'Correction subject',
            'teacher_id' => $teacher->id,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
        ]);
        foreach ([$student, $classmate] as $learner) {
            Enrollment::create(['class_id' => $classroom->id, 'student_id' => $learner->id, 'status' => 'active']);
        }

        $action = app(QuarterGradebooks::class);
        $book1 = $action->open($classroom, $q1);
        $action->weights($book1, ['general' => 40, 'quiz' => 60, 'project' => 0, 'exam' => 0]);
        $q1General = $action->assessment($book1, ['title' => 'Q1 general', 'max_score' => 100, 'category' => 'general']);
        $q1Quiz = $action->assessment($book1, ['title' => 'Q1 quiz', 'max_score' => 50, 'category' => 'quiz']);
        $q1General->grades()->where('student_id', $student->id)->update(['score' => 80]);
        $q1General->grades()->where('student_id', $classmate->id)->update(['score' => 90]);
        $q1Quiz->grades()->where('student_id', $student->id)->update(['score' => 25]);
        $q1Quiz->grades()->where('student_id', $classmate->id)->update(['score' => 40]);
        $quarterPublication = $action->publish($book1);

        $book2 = $action->open($classroom, $q2);
        $action->weights($book2, ['general' => 100, 'quiz' => 0, 'project' => 0, 'exam' => 0]);
        $q2General = $action->assessment($book2, ['title' => 'Q2 general', 'max_score' => 100, 'category' => 'general']);
        $q2General->grades()->where('student_id', $student->id)->update(['score' => 70]);
        $q2General->grades()->where('student_id', $classmate->id)->update(['score' => 80]);
        $action->publish($book2);

        $semesterPublication = $withSemester ? $action->semester($classroom) : null;

        return compact(
            'teacher', 'admin', 'student', 'classmate', 'semester', 'q1', 'q2', 'classroom',
            'book1', 'book2', 'q1General', 'q1Quiz', 'q2General', 'quarterPublication', 'semesterPublication'
        );
    }

    private function correct(QuarterPublication $publication, User $student, array $scores, string $reason = 'The recorded score was attached to the wrong item.')
    {
        return $this->post(route('publication.corrections.store', $publication), [
            'student_id' => $student->id,
            'reason' => $reason,
            'scores' => $scores,
        ]);
    }

    #[Test]
    public function admin_correction_appends_revisions_and_updates_student_and_guardian_visible_results(): void
    {
        extract($this->fixture());
        $baseQuarter = $quarterPublication->fresh()->snapshot;
        $baseSemester = $semesterPublication->fresh()->snapshot;

        $this->actingAs($admin)
            ->get(route('publication.corrections.show', [
                'publication' => $quarterPublication->id,
                'student_id' => $student->id,
            ]))
            ->assertOk()
            ->assertSee('Corrected Learner')
            ->assertSee('62.00%')
            ->assertSee('Record a correction');

        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 45])
            ->assertRedirect(route('publication.corrections.show', [
                'publication' => $quarterPublication->id,
                'student_id' => $student->id,
            ]))
            ->assertSessionHas('success');

        $revision = QuarterCorrectionRevision::firstOrFail();
        $this->assertSame(1, $revision->revision_number);
        $this->assertSame($student->id, $revision->student_id);
        $this->assertSame($admin->id, $revision->corrected_by);
        $this->assertSame('62.00', $revision->previous_result['grade']);
        $this->assertSame('90.00', $revision->result['grade']);
        $this->assertCount(2, $revision->changes);
        $this->assertSame(90, collect($revision->changes)->firstWhere('assessment_id', $q1General->id)['new_score']);
        $this->assertSame(45, collect($revision->changes)->firstWhere('assessment_id', $q1Quiz->id)['new_score']);
        $this->assertSame('90.00', PublishedResults::quarterResult($quarterPublication, $student->id)['grade']);
        $this->assertSame('84.00', PublishedResults::quarterResult($quarterPublication, $classmate->id)['grade']);

        // Original snapshots and source score rows are untouched.
        $this->assertSame($baseQuarter, $quarterPublication->fresh()->snapshot);
        $this->assertSame($baseSemester, $semesterPublication->fresh()->snapshot);
        $this->assertSame(80, $q1General->grades()->where('student_id', $student->id)->firstOrFail()->score);
        $this->assertSame(25, $q1Quiz->grades()->where('student_id', $student->id)->firstOrFail()->score);

        // One semester revision for exactly one student; the classmate keeps the original card.
        $semesterRevision = SemesterCorrectionRevision::firstOrFail();
        $this->assertSame(1, $semesterRevision->revision_number);
        $this->assertSame($revision->id, $semesterRevision->quarter_correction_revision_id);
        $this->assertSame('66.00', $semesterRevision->previous_result['grade']);
        $this->assertSame('80.00', $semesterRevision->result['grade']);
        $effective = PublishedResults::semesterSnapshot($semesterPublication);
        $this->assertSame('80.00', $effective['results'][(string) $student->id]['grade']);
        $this->assertSame('90.00', $effective['results'][(string) $student->id]['quarters'][0]['grade']);
        $this->assertSame('82.00', $effective['results'][(string) $classmate->id]['grade']);
        $this->assertArrayNotHasKey('correction', $effective['results'][(string) $classmate->id]);

        // Student and linked guardian see updated results, but not the internal reason.
        $this->actingAs($student)->get(route('quarters.report', $quarterPublication))
            ->assertOk()
            ->assertSee('Corrected')
            ->assertSee('90.00%')
            ->assertDontSee('wrong item');
        $this->get(route('semester.report', $semesterPublication))
            ->assertOk()
            ->assertSee('Semester grade: 80.00%')
            ->assertSee('Corrected')
            ->assertDontSee('wrong item');

        $guardian = Guardian::create(['name' => 'Linked Guardian', 'email' => 'guardian@example.test']);
        GuardianStudentLink::create(['guardian_id' => $guardian->id, 'student_id' => $student->id, 'linked_by' => $admin->id]);
        $token = app(GuardianAccess::class)->issue($guardian, 7, $admin->id);
        [$raw] = app(GuardianAccess::class)->redeem($token);
        $this->withCookie(GuardianAccess::COOKIE, $raw)
            ->get(route('guardian.report', [$student, $semesterPublication]))
            ->assertOk()
            ->assertSee('Semester grade: 80.00%')
            ->assertSee('Corrected')
            ->assertDontSee('wrong item');

        // The staff history keeps the reason and the score delta.
        $this->actingAs($teacher)
            ->get(route('publication.corrections.show', [
                'publication' => $quarterPublication->id,
                'student_id' => $student->id,
            ]))
            ->assertOk()
            ->assertSee('The recorded score was attached to the wrong item.')
            ->assertSee('80 → 90')
            ->assertSee('25 → 45');

        // A second correction appends a new revision, never mutating the first.
        $this->correct($quarterPublication, $student, [$q1General->id => 100, $q1Quiz->id => 50]);
        $this->assertSame(2, QuarterCorrectionRevision::count());
        $this->assertSame(2, SemesterCorrectionRevision::count());
        $this->assertSame('90.00', QuarterCorrectionRevision::orderBy('revision_number')->first()->result['grade']);
        $this->assertSame('100.00', QuarterCorrectionRevision::orderByDesc('revision_number')->first()->result['grade']);
        $this->assertSame('85.00', PublishedResults::semesterSnapshot($semesterPublication)['results'][(string) $student->id]['grade']);
        $this->assertSame($baseQuarter, $quarterPublication->fresh()->snapshot);
        $this->assertSame($baseSemester, $semesterPublication->fresh()->snapshot);
    }

    #[Test]
    public function corrections_are_scoped_per_student_and_do_not_leak_to_classmates(): void
    {
        extract($this->fixture());

        $this->actingAs($admin);
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 45]);
        $this->correct($quarterPublication, $classmate, [$q1General->id => 100, $q1Quiz->id => 50]);

        $effective = PublishedResults::semesterSnapshot($semesterPublication);
        $this->assertSame('80.00', $effective['results'][(string) $student->id]['grade']);
        $this->assertSame('90.00', $effective['results'][(string) $classmate->id]['grade']);
        $this->assertSame(2, SemesterCorrectionRevision::count());
        $this->assertSame(1, SemesterCorrectionRevision::where('student_id', $student->id)->count());
        $this->assertSame(1, SemesterCorrectionRevision::where('student_id', $classmate->id)->count());
        $this->assertSame('84.00', $semesterPublication->fresh()->snapshot['results'][(string) $classmate->id]['quarters'][0]['grade']);

        $this->actingAs($student)->get(route('semester.report', $semesterPublication))
            ->assertOk()->assertSee('Semester grade: 80.00%')->assertDontSee('Semester grade: 90.00%');
    }

    #[Test]
    public function correction_access_and_score_validation_are_strict_but_allow_the_assigned_teacher(): void
    {
        extract($this->fixture());
        $otherTeacher = User::factory()->teacher()->create();
        $outsider = User::factory()->student()->create();

        $this->actingAs($otherTeacher)
            ->get(route('publication.corrections.show', $quarterPublication))
            ->assertForbidden();
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 45])->assertForbidden();

        $this->actingAs($student)
            ->get(route('publication.corrections.show', $quarterPublication))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->get(route('publication.corrections.show', [
                'publication' => $quarterPublication->id,
                'student_id' => $student->id,
            ]))->assertOk();

        $this->correct($quarterPublication, $student, [$q1General->id => 80, $q1Quiz->id => 25])
            ->assertStatus(422);
        $this->correct($quarterPublication, $student, [$q1General->id => 101, $q1Quiz->id => 50])
            ->assertStatus(422);
        $this->correct($quarterPublication, $student, [$q1General->id => 90])
            ->assertStatus(422);
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 50, 999999 => 1])
            ->assertStatus(422);
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 50], 'short')
            ->assertSessionHasErrors('reason');
        $this->assertSame(0, QuarterCorrectionRevision::count());

        $this->correct($quarterPublication, $outsider, [$q1General->id => 90, $q1Quiz->id => 50])
            ->assertStatus(422);

        // The currently assigned teacher is allowed even though they are not an admin.
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 45])
            ->assertRedirect();
        $this->assertSame($teacher->id, QuarterCorrectionRevision::firstOrFail()->corrected_by);
    }

    #[Test]
    public function a_correction_before_semester_publication_is_averaged_into_the_future_card(): void
    {
        extract($this->fixture(false));
        $this->assertNull($semesterPublication);

        $this->actingAs($admin);
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 45])
            ->assertRedirect();
        $this->assertSame(0, SemesterCorrectionRevision::count());

        $this->actingAs($teacher);
        $report = app(QuarterGradebooks::class)->semester($classroom);
        $result = $report->snapshot['results'][(string) $student->id];

        $this->assertSame('80.00', $result['grade']);
        $this->assertSame('90.00', $result['quarters'][0]['grade']);
        $this->assertSame(1, $result['quarters'][0]['correction']['revision']);
        $this->assertSame('70.00', $result['quarters'][1]['grade']);
        $this->assertNull($result['quarters'][1]['correction']);

        // The corrected quarter snapshot itself remains the immutable original.
        $this->assertSame('62.00', $quarterPublication->fresh()->snapshot['results'][(string) $student->id]['grade']);
    }

    #[Test]
    public function correction_revisions_are_append_only_at_the_database_level(): void
    {
        extract($this->fixture());
        $this->actingAs($admin);
        $this->correct($quarterPublication, $student, [$q1General->id => 90, $q1Quiz->id => 45])->assertRedirect();

        foreach ([QuarterCorrectionRevision::firstOrFail(), SemesterCorrectionRevision::firstOrFail()] as $revision) {
            foreach (['update', 'delete'] as $operation) {
                try {
                    DB::transaction(function () use ($revision, $operation) {
                        $table = $revision->getTable();
                        if ($operation === 'update') {
                            DB::table($table)->where('id', $revision->id)->update(['reason' => 'tampered']);
                        } else {
                            DB::table($table)->where('id', $revision->id)->delete();
                        }
                    });
                    $this->fail('Correction revisions must be immutable.');
                } catch (\Illuminate\Database\QueryException $exception) {
                    $this->assertStringContainsString('immutable', $exception->getMessage());
                }
            }
        }
        $this->assertSame('The recorded score was attached to the wrong item.', QuarterCorrectionRevision::firstOrFail()->reason);
    }

    #[Test]
    public function admin_can_view_published_reports_but_outsiders_cannot(): void
    {
        extract($this->fixture(false));
        $outsider = User::factory()->student()->create();

        $this->actingAs($admin)->get(route('quarters.report', $quarterPublication))->assertOk()->assertSee('Corrected Learner');
        $this->actingAs($outsider)->get(route('quarters.report', $quarterPublication))->assertForbidden();

        $this->actingAs($teacher);
        $report = app(QuarterGradebooks::class)->semester($classroom);
        $this->actingAs($outsider)->get(route('semester.report', $report))->assertForbidden();
    }
}
