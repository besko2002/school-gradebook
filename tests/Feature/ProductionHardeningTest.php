<?php

namespace Tests\Feature;

use App\Actions\QuarterGradebooks;
use App\Models\ClassInvite;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    #[Test]
    public function invite_revocation_follows_current_classroom_teacher_ownership_and_never_flashes_tokens(): void
    {
        $teacherA = User::factory()->teacher()->create();
        $teacherB = User::factory()->teacher()->create();
        $admin = User::factory()->admin()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacherA->id]);

        // Teacher A issues an invite; response renders directly with no-store and never flashes invite_url in session.
        $issued = $this->actingAs($teacherA)->post(route('teacher.invites.store', $classroom));
        $issued->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Course invite link issued');

        $inviteUrl = (string) $issued->viewData('inviteUrl');
        $rawToken = basename((string) parse_url($inviteUrl, PHP_URL_PATH));
        $this->assertNotSame('', $rawToken);
        $this->assertStringNotContainsString($rawToken, json_encode(session()->all()));

        $invite = ClassInvite::firstOrFail();
        $this->assertSame($teacherA->id, $invite->teacher_id);

        // Admin reassigns the classroom from Teacher A to Teacher B.
        $this->actingAs($admin)->post(route('admin.classes.assign-teacher', $classroom), [
            'teacher_id' => $teacherB->id,
        ])->assertRedirect();

        // Previous teacher (original invite author) can no longer revoke the invite.
        $this->actingAs($teacherA)->post(route('teacher.invites.revoke', $invite))->assertForbidden();
        $this->assertNull($invite->fresh()->revoked_at);

        // Current class teacher CAN revoke the invite issued by the previous teacher.
        $this->actingAs($teacherB)->post(route('teacher.invites.revoke', $invite))->assertRedirect();
        $this->assertNotNull($invite->fresh()->revoked_at);
    }

    #[Test]
    public function re_enrolling_dropped_or_completed_students_reactivates_existing_enrollment_row(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $studentA = User::factory()->student()->create();
        $studentB = User::factory()->student()->create();
        $classroom = Classroom::factory()->create(['teacher_id' => $teacher->id]);

        // Admin re-enrollment path: dropped -> active.
        Enrollment::create([
            'class_id' => $classroom->id,
            'student_id' => $studentA->id,
            'status' => 'dropped',
        ]);

        $this->actingAs($admin)->post(route('admin.classes.enroll-student', $classroom), [
            'student_id' => $studentA->id,
        ])->assertRedirect();

        $this->assertSame(1, Enrollment::where('class_id', $classroom->id)->where('student_id', $studentA->id)->count());
        $this->assertSame('active', Enrollment::where('class_id', $classroom->id)->where('student_id', $studentA->id)->firstOrFail()->status);

        // Student invite join path: completed -> active.
        Enrollment::create([
            'class_id' => $classroom->id,
            'student_id' => $studentB->id,
            'status' => 'completed',
        ]);
        $token = 'reactivate-invite-token';
        ClassInvite::create([
            'class_id' => $classroom->id,
            'teacher_id' => $teacher->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($studentB)->post(route('student.classes.join'), [
            'invite_token' => $token,
        ])->assertRedirect(route('student.classes.show', $classroom));

        $this->assertSame(1, Enrollment::where('class_id', $classroom->id)->where('student_id', $studentB->id)->count());
        $this->assertSame('active', Enrollment::where('class_id', $classroom->id)->where('student_id', $studentB->id)->firstOrFail()->status);
    }

    #[Test]
    public function admin_validates_composite_uniqueness_parent_child_integrity_and_blocks_quarter_reparenting(): void
    {
        $this->signInAsAdmin();
        $teacher = User::factory()->teacher()->create();

        $year1 = SchoolYear::create(['name' => '2030-2031']);
        $year2 = SchoolYear::create(['name' => '2031-2032']);
        $sem1 = Semester::create(['school_year_id' => $year1->id, 'name' => 'Fall']);
        $sem2 = Semester::create(['school_year_id' => $year2->id, 'name' => 'Spring']);

        // Duplicate semester name in same school year is rejected; same name in another year is allowed.
        $this->post(route('admin.semesters.store'), [
            'school_year_id' => $year1->id,
            'name' => 'Fall',
        ])->assertSessionHasErrors('name');
        $this->post(route('admin.semesters.store'), [
            'school_year_id' => $year2->id,
            'name' => 'Fall',
        ])->assertRedirect(route('admin.semesters.index'));

        $q1 = Quarter::create(['semester_id' => $sem1->id, 'name' => 'Q1']);
        $q2 = Quarter::create(['semester_id' => $sem2->id, 'name' => 'Q1']);

        // Duplicate quarter name within the same semester is rejected.
        $this->post(route('admin.quarters.store'), [
            'semester_id' => $sem1->id,
            'name' => 'Q1',
        ])->assertSessionHasErrors('name');

        // Section parent-child validation: semester must belong to school year, quarter must belong to semester.
        $this->post(route('admin.sections.store'), [
            'name' => 'Bad Semester Year',
            'school_year_id' => $year1->id,
            'semester_id' => $sem2->id,
        ])->assertSessionHasErrors('semester_id');

        $this->post(route('admin.sections.store'), [
            'name' => 'Bad Quarter Semester',
            'school_year_id' => $year1->id,
            'semester_id' => $sem1->id,
            'quarter_id' => $q2->id,
        ])->assertSessionHasErrors('quarter_id');

        $this->post(route('admin.sections.store'), [
            'name' => 'Valid Section',
            'school_year_id' => $year1->id,
            'semester_id' => $sem1->id,
            'quarter_id' => $q1->id,
        ])->assertRedirect(route('admin.sections.index'));
        $this->assertDatabaseHas('sections', ['name' => 'Valid Section', 'quarter_id' => $q1->id]);

        // Once a quarter gradebook exists for Q1, reparenting Q1 to another semester must be rejected.
        $classroom = Classroom::factory()->create([
            'teacher_id' => $teacher->id,
            'semester_id' => $sem1->id,
            'semester' => $sem1->name,
        ]);
        $this->actingAs($teacher);
        app(QuarterGradebooks::class)->open($classroom, $q1);

        $this->signInAsAdmin();
        $this->put(route('admin.quarters.update', $q1), [
            'semester_id' => $sem2->id,
            'name' => 'Q1 Moved',
        ])->assertSessionHasErrors('semester_id');
        $this->assertSame($sem1->id, $q1->fresh()->semester_id);

        // Renaming within the same semester still works.
        $this->put(route('admin.quarters.update', $q1), [
            'semester_id' => $sem1->id,
            'name' => 'Quarter 1',
        ])->assertRedirect(route('admin.quarters.index'));
        $this->assertSame('Quarter 1', $q1->fresh()->name);
    }

    #[Test]
    public function application_has_zero_closure_routes_and_supports_route_caching(): void
    {
        foreach (Route::getRoutes() as $route) {
            $action = $route->getAction('uses');
            $this->assertFalse(
                $action instanceof \Closure,
                sprintf('Route [%s] uses a Closure action and breaks php artisan route:cache.', $route->uri()),
            );
        }

        try {
            $this->artisan('route:cache')->assertSuccessful();
        } finally {
            $this->artisan('route:clear')->assertSuccessful();
        }
    }
}
