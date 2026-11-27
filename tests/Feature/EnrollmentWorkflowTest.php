<?php

namespace Tests\Feature;

use App\Actions\QuarterGradebooks;
use App\Models\{Classroom, Enrollment, Quarter, QuarterPublication, SchoolYear, Semester, User};
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EnrollmentWorkflowTest extends TestCase
{
    private function term(string $name): Semester
    {
        $year = SchoolYear::firstOrCreate(['name' => 'Workflow year']);
        return Semester::create(['school_year_id' => $year->id, 'name' => $name]);
    }

    private function classroom(Semester $semester, User $teacher, string $name): Classroom
    {
        return Classroom::factory()->create([
            'name' => $name,
            'code' => strtoupper(substr(md5($name.microtime()), 0, 8)),
            'teacher_id' => $teacher->id,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
        ]);
    }

    private function publishQuarter(Classroom $classroom, Quarter $quarter): QuarterPublication
    {
        $action = app(QuarterGradebooks::class);
        $book = $action->open($classroom, $quarter);
        $assessment = $action->assessment($book, ['title' => 'Workflow item', 'max_score' => 100, 'category' => 'general']);
        foreach ($book->roster as $studentId) {
            $assessment->grades()->where('student_id', $studentId)->update(['score' => 80]);
        }
        return $action->publish($book);
    }

    #[Test]
    public function admin_transfers_a_student_and_keeps_history_published_grades_and_retries_safe(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create(['name' => 'Moving Student']);
        $semester = $this->term('Fall');
        $quarter = Quarter::create(['semester_id' => $semester->id, 'name' => 'Q1']);
        $source = $this->classroom($semester, $teacher, 'Source class');
        $target = $this->classroom($semester, $teacher, 'Target class');
        Enrollment::create(['class_id' => $source->id, 'student_id' => $student->id, 'status' => 'active']);

        $this->actingAs($teacher);
        $publication = $this->publishQuarter($source, $quarter);
        $snapshot = $publication->fresh()->snapshot;

        $this->actingAs($admin);
        $preview = $this->get(route('admin.classes.transfer.preview', [
            'classroom' => $source->id,
            'student_id' => $student->id,
            'action' => 'transfer',
            'destination_class_id' => $target->id,
        ]))->assertOk()->assertSee('Transfer preview')->assertSee('Preserved history');
        $this->assertSame(1, $preview->viewData('preview')['preserved']['quarter_publications']);
        $this->assertTrue($preview->viewData('preview')['ok']);

        $this->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id,
            'action' => 'transfer',
            'destination_class_id' => $target->id,
        ])->assertRedirect(route('admin.classes.show', $source));

        $this->assertSame('dropped', Enrollment::where('class_id', $source->id)->where('student_id', $student->id)->firstOrFail()->status);
        $this->assertSame('active', Enrollment::where('class_id', $target->id)->where('student_id', $student->id)->firstOrFail()->status);
        $this->assertSame(1, Enrollment::where('class_id', $source->id)->where('student_id', $student->id)->count());
        $this->assertSame(1, Enrollment::where('class_id', $target->id)->where('student_id', $student->id)->count());
        $this->assertSame($snapshot, $publication->fresh()->snapshot);

        $this->actingAs($student)->get(route('quarters.report', $publication))
            ->assertOk()
            ->assertSee('Moving Student')
            ->assertSee('80.00%');

        // Retrying the transfer is a no-op and never duplicates the destination.
        $this->actingAs($admin)->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id,
            'action' => 'transfer',
            'destination_class_id' => $target->id,
        ])->assertRedirect(route('admin.classes.show', $source))->assertSessionHas('success');
        $this->assertSame(1, Enrollment::where('class_id', $target->id)->where('student_id', $student->id)->count());
    }

    #[Test]
    public function transfer_and_withdraw_reject_unavailable_history_without_overwriting_it(): void
    {
        $admin = $this->signInAsAdmin();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $semester = $this->term('Fall');
        $source = $this->classroom($semester, $teacher, 'Source class');
        $target = $this->classroom($semester, $teacher, 'Target class');

        // Never enrolled.
        $this->get(route('admin.classes.transfer.preview', [
            'classroom' => $source->id,
            'student_id' => $student->id,
            'action' => 'withdraw',
        ]))->assertOk()->assertSee('never been enrolled');
        $this->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id, 'action' => 'withdraw',
        ])->assertStatus(422);

        // Inactive destination history is never overwritten.
        Enrollment::create(['class_id' => $source->id, 'student_id' => $student->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $target->id, 'student_id' => $student->id, 'status' => 'dropped']);
        $this->get(route('admin.classes.transfer.preview', [
            'classroom' => $source->id,
            'student_id' => $student->id,
            'action' => 'transfer',
            'destination_class_id' => $target->id,
        ]))->assertOk()->assertSee('inactive enrollment');
        $this->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id,
            'action' => 'transfer',
            'destination_class_id' => $target->id,
        ])->assertStatus(422);
        $this->assertSame('active', Enrollment::where('class_id', $source->id)->where('student_id', $student->id)->firstOrFail()->status);
        $this->assertSame('dropped', Enrollment::where('class_id', $target->id)->where('student_id', $student->id)->firstOrFail()->status);

        // Withdrawal ends current membership but keeps the source row.
        $this->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id, 'action' => 'withdraw',
        ])->assertRedirect(route('admin.classes.show', $source));
        $this->assertSame('dropped', Enrollment::where('class_id', $source->id)->where('student_id', $student->id)->firstOrFail()->status);

        $this->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id, 'action' => 'withdraw',
        ])->assertRedirect(route('admin.classes.show', $source))->assertSessionHas('success');
        $this->assertSame(1, Enrollment::where('class_id', $source->id)->where('student_id', $student->id)->count());
    }

    #[Test]
    public function rollover_moves_active_students_skips_inactive_history_and_preserves_published_results(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $normal = User::factory()->student()->create(['name' => 'Normal Student']);
        $already = User::factory()->student()->create(['name' => 'Already There']);
        $blocked = User::factory()->student()->create(['name' => 'Blocked Student']);
        $fall = $this->term('Fall');
        $spring = $this->term('Spring');
        $quarter = Quarter::create(['semester_id' => $fall->id, 'name' => 'Fall Q1']);
        $source = $this->classroom($fall, $teacher, 'Fall class');
        $target = $this->classroom($spring, $teacher, 'Spring class');
        foreach ([$normal, $already, $blocked] as $student) {
            Enrollment::create(['class_id' => $source->id, 'student_id' => $student->id, 'status' => 'active']);
        }
        Enrollment::create(['class_id' => $target->id, 'student_id' => $already->id, 'status' => 'active']);
        Enrollment::create(['class_id' => $target->id, 'student_id' => $blocked->id, 'status' => 'dropped']);

        $this->actingAs($teacher);
        $publication = $this->publishQuarter($source, $quarter);
        $snapshot = $publication->fresh()->snapshot;

        $this->actingAs($admin);
        $preview = $this->get(route('admin.classes.rollover.preview', [
            'classroom' => $source->id,
            'target_class_id' => $target->id,
        ]))->assertOk()->assertSee('Term rollover preview')->assertSee('Blocked Student');
        $this->assertSame(2, $preview->viewData('preview')['eligible']);
        $this->assertSame(1, $preview->viewData('preview')['blocked_rows']);
        $this->assertSame(1, $preview->viewData('preview')['preserved']['quarter_publications']);

        $this->post(route('admin.classes.rollover', $source), ['target_class_id' => $target->id])
            ->assertRedirect(route('admin.classes.show', $source));

        $this->assertSame('completed', Enrollment::where('class_id', $source->id)->where('student_id', $normal->id)->firstOrFail()->status);
        $this->assertSame('completed', Enrollment::where('class_id', $source->id)->where('student_id', $already->id)->firstOrFail()->status);
        $this->assertSame('active', Enrollment::where('class_id', $source->id)->where('student_id', $blocked->id)->firstOrFail()->status);
        $this->assertSame('active', Enrollment::where('class_id', $target->id)->where('student_id', $normal->id)->firstOrFail()->status);
        $this->assertSame('active', Enrollment::where('class_id', $target->id)->where('student_id', $already->id)->firstOrFail()->status);
        $this->assertSame('dropped', Enrollment::where('class_id', $target->id)->where('student_id', $blocked->id)->firstOrFail()->status);
        $this->assertSame(1, Enrollment::where('class_id', $target->id)->where('student_id', $normal->id)->count());
        $this->assertSame($snapshot, $publication->fresh()->snapshot);

        $this->actingAs($normal)->get(route('quarters.report', $publication))->assertOk()->assertSee('80.00%');

        $this->actingAs($admin);
        $this->post(route('admin.classes.rollover', $source), ['target_class_id' => $target->id])
            ->assertRedirect(route('admin.classes.show', $source))->assertSessionHas('success');
        $this->assertSame(1, Enrollment::where('class_id', $target->id)->where('student_id', $normal->id)->count());
        $this->assertSame(6, Enrollment::count());
    }

    #[Test]
    public function rollover_requires_two_resolved_and_different_semesters(): void
    {
        $this->signInAsAdmin();
        $teacher = User::factory()->teacher()->create();
        $fall = $this->term('Fall');
        $same = $this->classroom($fall, $teacher, 'Same term');
        $source = $this->classroom($fall, $teacher, 'Source term');
        $other = $this->term('Spring');
        $target = $this->classroom($other, $teacher, 'Other term');
        $noTerm = Classroom::factory()->create(['teacher_id' => $teacher->id, 'semester_id' => null, 'name' => 'Legacy term']);

        $this->get(route('admin.classes.rollover.preview', [
            'classroom' => $source->id, 'target_class_id' => $same->id,
        ]))->assertOk()->assertSee('different semester');
        $this->post(route('admin.classes.rollover', $source), ['target_class_id' => $same->id])->assertStatus(422);
        $this->post(route('admin.classes.rollover', $source), ['target_class_id' => $noTerm->id])->assertStatus(422);
        $this->post(route('admin.classes.rollover', $source), ['target_class_id' => $target->id])->assertRedirect(route('admin.classes.show', $source));
    }

    #[Test]
    public function transfer_and_rollover_routes_are_admin_only(): void
    {
        $teacher = $this->signInAsTeacher();
        $student = User::factory()->student()->create();
        $semester = $this->term('Fall');
        $source = $this->classroom($semester, $teacher, 'Source class');
        $target = $this->classroom($semester, $teacher, 'Target class');
        Enrollment::create(['class_id' => $source->id, 'student_id' => $student->id, 'status' => 'active']);

        $this->get(route('admin.classes.transfer.preview', [
            'classroom' => $source->id, 'student_id' => $student->id, 'action' => 'withdraw',
        ]))->assertForbidden();
        $this->post(route('admin.classes.transfer', $source), [
            'student_id' => $student->id, 'action' => 'withdraw',
        ])->assertForbidden();
        $this->get(route('admin.classes.rollover.preview', [
            'classroom' => $source->id, 'target_class_id' => $target->id,
        ]))->assertForbidden();

        $this->actingAs(User::factory()->student()->create())
            ->post(route('admin.classes.rollover', $source), ['target_class_id' => $target->id])
            ->assertForbidden();
    }
}
