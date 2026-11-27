<?php

namespace Tests\Feature;

use App\Actions\ImportRoster;
use App\Models\{Classroom, Enrollment, RosterImportBatch, RosterImportRow, SchoolYear, Semester, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RosterImportTest extends TestCase
{
    private function fixture(string $code = 'MATH-101'): array
    {
        $teacher = User::factory()->teacher()->create();
        $year = SchoolYear::create(['name' => 'Roster year']);
        $semester = Semester::create(['school_year_id' => $year->id, 'name' => 'Roster semester']);
        $classroom = Classroom::factory()->create([
            'code' => $code,
            'semester_id' => $semester->id,
            'semester' => $semester->name,
            'teacher_id' => $teacher->id,
        ]);

        return [$classroom, $semester, $teacher];
    }

    private function csv(array $rows, ?array $headers = null): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers ?? ImportRoster::HEADERS, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        return stream_get_contents($stream);
    }

    private function upload(string $contents, string $name = 'roster.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function preview(string $contents): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.roster-import.preview'), ['file' => $this->upload($contents)]);
    }

    #[Test]
    public function admins_can_download_the_documented_template_and_preview_without_writes(): void
    {
        $this->signInAsAdmin();
        [$classroom] = $this->fixture();

        $this->get(route('admin.roster-import.template'))
            ->assertOk()
            ->assertDownload('roster-import-template.csv');

        $response = $this->preview($this->csv([
            ['S-001', 'New Learner', 'new@example.test', $classroom->code, 'active'],
        ]));

        $batch = RosterImportBatch::firstOrFail();
        $response->assertRedirect(route('admin.roster-import.show', $batch));
        $this->assertSame('previewed', $batch->status);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(0, $batch->error_rows);
        $this->assertDatabaseMissing('users', ['student_number' => 'S-001']);
        $this->assertDatabaseCount('enrollments', 0);

        $this->get(route('admin.roster-import.show', $batch))
            ->assertOk()
            ->assertSee('Preview only')
            ->assertSee('S-001')
            ->assertSee('Confirm import');
    }

    #[Test]
    public function confirming_provisions_accounts_once_enrolls_and_shows_activation_links_once(): void
    {
        $this->signInAsAdmin();
        [$classroom, , $teacher] = $this->fixture();
        $existing = User::factory()->student()->create([
            'name' => 'Existing Learner',
            'email' => 'existing@example.test',
            'student_number' => 'S-001',
            'is_active' => true,
        ]);

        $this->preview($this->csv([
            ['S-001', 'Existing Learner', 'existing@example.test', $classroom->code, ''],
            ['S-002', 'New Learner', 'new@example.test', $classroom->code, 'active'],
        ]));
        $batch = RosterImportBatch::firstOrFail();

        $response = $this->post(route('admin.roster-import.confirm', $batch));
        $response->assertOk()
            ->assertSee('Roster import committed')
            ->assertSee('One-time activation link')
            ->assertSee('New Learner');

        $new = User::where('student_number', 'S-002')->firstOrFail();
        $this->assertSame('student', $new->role);
        $this->assertFalse($new->is_active);
        $this->assertSame('active', Enrollment::where('class_id', $classroom->id)->where('student_id', $new->id)->firstOrFail()->status);
        $this->assertSame('active', Enrollment::where('class_id', $classroom->id)->where('student_id', $existing->id)->firstOrFail()->status);
        $this->assertSame('committed', $batch->fresh()->status);
        $this->assertSame(2, $batch->fresh()->valid_rows);
        $this->assertCount(1, $response->viewData('tokens'));

        $token = array_values($response->viewData('tokens'))[0];
        $response->assertSee(route('activate.show', $token));

        // Retrying the same confirmation never regenerates links or duplicates rows.
        $this->post(route('admin.roster-import.confirm', $batch))
            ->assertRedirect(route('admin.roster-import.show', $batch))
            ->assertSessionHas('error');
        $this->assertSame(1, Enrollment::where('class_id', $classroom->id)->where('student_id', $new->id)->count());
        $this->assertSame(1, User::where('student_number', 'S-002')->count());
    }

    #[Test]
    public function any_row_or_header_error_blocks_the_whole_confirmation(): void
    {
        $this->signInAsAdmin();
        [$classroom, $semester] = $this->fixture();

        $this->preview($this->csv([
            ['S-001', 'Good Learner', 'good@example.test', $classroom->code, 'active'],
            ['S-002', 'Bad Email', 'not-an-email', $classroom->code, 'active'],
            ['S-003', 'Missing Class', 'third@example.test', 'NO-SUCH-CLASS', 'active'],
        ]));
        $batch = RosterImportBatch::firstOrFail();
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(2, $batch->error_rows);

        $this->post(route('admin.roster-import.confirm', $batch))
            ->assertRedirect(route('admin.roster-import.show', $batch))
            ->assertSessionHas('error');

        $this->assertSame('previewed', $batch->fresh()->status);
        $this->assertDatabaseMissing('users', ['student_number' => 'S-001']);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertTrue(RosterImportRow::where('line_number', 3)->firstOrFail()->errors !== null);

        // An invalid header is rejected before a batch exists.
        $missing = $this->csv([['S-009', 'No Email Column', $classroom->code]], ['student_number', 'name', 'class_code', 'enrollment_status']);
        $this->preview($missing)->assertSessionHasErrors('file');
        $this->assertSame(1, RosterImportBatch::count());

        $extraComma = $this->csv([])
            .'S-004,Extra,extra@example.test,'.$classroom->code.',active,unexpected'."\n";
        $this->preview($extraComma);
        $batch = RosterImportBatch::latest('id')->firstOrFail();
        $this->assertSame(1, $batch->error_rows);
        $this->post(route('admin.roster-import.confirm', $batch))->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['student_number' => 'S-004']);
    }

    #[Test]
    public function existing_identity_conflicts_and_duplicate_file_rows_are_errors_without_updates(): void
    {
        $this->signInAsAdmin();
        [$classroom] = $this->fixture();
        $existing = User::factory()->student()->create([
            'name' => 'Existing Learner',
            'email' => 'old@example.test',
            'student_number' => 'S-001',
        ]);
        $other = User::factory()->student()->create([
            'name' => 'Other Learner',
            'email' => 'other@example.test',
            'student_number' => 'S-002',
        ]);
        User::factory()->teacher()->create([
            'name' => 'Teacher Account',
            'email' => 'teacher@example.test',
            'student_number' => 'T-001',
        ]);

        $this->preview($this->csv([
            ['S-001', 'Existing Learner', 'new@example.test', $classroom->code, ''],
            ['S-002', 'Other Learner', 'different@example.test', $classroom->code, ''],
            ['S-003', 'Wrong Number', 'other@example.test', $classroom->code, ''],
            ['T-001', 'Teacher Account', 'teacher@example.test', $classroom->code, ''],
            ['S-004', 'Duplicate One', 'one@example.test', $classroom->code, ''],
            ['S-004', 'Duplicate Two', 'two@example.test', $classroom->code, ''],
        ]));
        $batch = RosterImportBatch::firstOrFail();
        $this->assertSame(0, $batch->valid_rows);
        $this->assertSame(6, $batch->error_rows);

        $this->post(route('admin.roster-import.confirm', $batch))->assertSessionHas('error');
        $this->assertSame('old@example.test', $existing->fresh()->email);
        $this->assertSame('other@example.test', $other->fresh()->email);
        $this->assertDatabaseMissing('users', ['student_number' => 'S-003']);
        $this->assertDatabaseCount('enrollments', 0);
    }

    #[Test]
    public function confirmation_rechecks_live_classes_and_enrollments_instead_of_trusting_the_preview(): void
    {
        $this->signInAsAdmin();
        [$classroom] = $this->fixture();
        $existing = User::factory()->student()->create([
            'name' => 'Existing Learner',
            'email' => 'existing@example.test',
            'student_number' => 'S-001',
        ]);

        $this->preview($this->csv([
            ['S-001', 'Existing Learner', 'existing@example.test', $classroom->code, 'active'],
        ]));
        $batch = RosterImportBatch::firstOrFail();
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $existing->id, 'status' => 'active']);

        $this->post(route('admin.roster-import.confirm', $batch))->assertOk();
        $this->assertSame(1, Enrollment::where('class_id', $classroom->id)->where('student_id', $existing->id)->count());

        // A class removed after preview blocks the next confirmation.
        $this->preview($this->csv([
            ['S-002', 'New Learner', 'new@example.test', $classroom->code, 'active'],
        ]));
        $second = RosterImportBatch::latest('id')->firstOrFail();
        $classroom->update(['code' => 'CHANGED-999']);

        $this->post(route('admin.roster-import.confirm', $second))
            ->assertRedirect(route('admin.roster-import.show', $second))
            ->assertSessionHas('error');
        $this->assertSame('previewed', $second->fresh()->status);
        $this->assertDatabaseMissing('users', ['student_number' => 'S-002']);
    }

    #[Test]
    public function blank_status_keeps_existing_status_while_explicit_status_updates_it(): void
    {
        $this->signInAsAdmin();
        [$classroom] = $this->fixture();
        $student = User::factory()->student()->create([
            'name' => 'Existing Learner',
            'email' => 'existing@example.test',
            'student_number' => 'S-001',
        ]);
        Enrollment::create(['class_id' => $classroom->id, 'student_id' => $student->id, 'status' => 'active']);

        $this->preview($this->csv([
            ['S-001', 'Existing Learner', 'existing@example.test', $classroom->code, ''],
            ['S-002', 'Second Learner', 'second@example.test', $classroom->code, 'active'],
        ]));
        $batch = RosterImportBatch::firstOrFail();
        $this->post(route('admin.roster-import.confirm', $batch))->assertOk();
        $this->assertSame('active', Enrollment::where('student_id', $student->id)->firstOrFail()->status);

        $this->preview($this->csv([
            ['S-001', 'Existing Learner', 'existing@example.test', $classroom->code, 'completed'],
        ]));
        $second = RosterImportBatch::latest('id')->firstOrFail();
        $this->post(route('admin.roster-import.confirm', $second))->assertOk();
        $this->assertSame('completed', Enrollment::where('student_id', $student->id)->firstOrFail()->status);
        $this->assertSame(1, Enrollment::where('student_id', $student->id)->count());
    }

    #[Test]
    public function reimporting_an_identical_file_is_safe_and_does_not_issue_a_second_activation_link(): void
    {
        $this->signInAsAdmin();
        [$classroom] = $this->fixture();
        $contents = $this->csv([
            ['S-001', 'New Learner', 'new@example.test', $classroom->code, 'active'],
        ]);

        $this->preview($contents);
        $first = RosterImportBatch::firstOrFail();
        $this->post(route('admin.roster-import.confirm', $first))->assertOk();
        $new = User::where('student_number', 'S-001')->firstOrFail();
        $this->assertFalse($new->is_active);
        $tokenHash = $new->activation_token_hash;

        $this->preview($contents);
        $second = RosterImportBatch::latest('id')->firstOrFail();
        $response = $this->post(route('admin.roster-import.confirm', $second))->assertOk();
        $this->assertCount(0, $response->viewData('tokens'));
        $this->assertSame(1, User::where('student_number', 'S-001')->count());
        $this->assertSame(1, Enrollment::where('class_id', $classroom->id)->where('student_id', $new->id)->count());
        $this->assertSame($tokenHash, $new->fresh()->activation_token_hash);
    }

    #[Test]
    public function batches_are_admin_scoped_and_routes_are_admin_only(): void
    {
        $admin = $this->signInAsAdmin();
        [$classroom, , $teacher] = $this->fixture();
        $this->preview($this->csv([
            ['S-001', 'New Learner', 'new@example.test', $classroom->code, 'active'],
        ]));
        $batch = RosterImportBatch::firstOrFail();

        $other = User::factory()->admin()->create();
        $this->actingAs($other)->get(route('admin.roster-import.show', $batch))->assertNotFound();
        $this->actingAs($teacher)->get(route('admin.roster-import.index'))->assertForbidden();
        $this->actingAs($teacher)->post(route('admin.roster-import.confirm', $batch))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.roster-import.index'))
            ->assertOk()
            ->assertSee('roster.csv')
            ->assertSee('Preview only');
    }

    #[Test]
    public function csv_row_and_size_limits_are_enforced(): void
    {
        $this->signInAsAdmin();
        [$classroom] = $this->fixture();

        $rows = [];
        for ($i = 1; $i <= ImportRoster::MAX_ROWS + 1; $i++) {
            $rows[] = ['S-'.$i, 'Learner '.$i, 'learner'.$i.'@example.test', $classroom->code, 'active'];
        }
        $this->preview($this->csv($rows))->assertSessionHasErrors('file');
        $this->assertSame(0, RosterImportBatch::count());

        // Column order may differ when all five documented headers are present.
        $this->preview($this->csv([
            ['New Learner', 'S-001', 'active', 'new@example.test', $classroom->code],
        ], ['name', 'student_number', 'enrollment_status', 'email', 'class_code']));
        $batch = RosterImportBatch::firstOrFail();
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(0, $batch->error_rows);
    }
}
