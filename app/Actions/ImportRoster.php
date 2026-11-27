<?php

namespace App\Actions;

use App\Models\{Classroom, Enrollment, RosterImportBatch, RosterImportRow, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CSV roster import with a durable, read-only preview and an all-or-nothing
 * confirmation. A preview is persisted as staging rows so confirmation rechecks
 * every decision against current accounts and classes instead of trusting a
 * browser-hidden payload.
 *
 * The format borrows only generic roster concepts (stable student identifier,
 * name, email, class code, enrollment status). It is not an OneRoster
 * implementation and makes no conformance claim.
 */
class ImportRoster
{
    public const HEADERS = ['student_number', 'name', 'email', 'class_code', 'enrollment_status'];
    public const MAX_ROWS = 2000;
    public const STATUSES = ['active', 'completed', 'dropped'];

    public function __construct(private readonly ProvisionAccount $provisionAccount)
    {
    }

    /**
     * @return array{original_name: string, file_hash: string, rows: array<int, array>}
     */
    public function parse(UploadedFile $file): array
    {
        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw ValidationException::withMessages(['file' => 'The CSV file could not be read.']);
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        if (str_contains($contents, "\0")) {
            throw ValidationException::withMessages(['file' => 'The CSV file contains binary data.']);
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $headers = fgetcsv($stream, null, ',', '"', '');
        if ($headers === false) {
            fclose($stream);
            throw ValidationException::withMessages(['file' => 'The CSV file is empty.']);
        }

        $headers = array_map(fn ($header) => mb_strtolower(trim((string) $header)), $headers);
        if ($headers === ['']) {
            fclose($stream);
            throw ValidationException::withMessages(['file' => 'The CSV file is empty.']);
        }

        $positions = [];
        $headerErrors = [];
        foreach ($headers as $position => $header) {
            if ($header === '') {
                $headerErrors[] = 'Blank column header.';
            } elseif (!in_array($header, self::HEADERS, true)) {
                $headerErrors[] = "Unknown column '{$header}'.";
            } elseif (array_key_exists($header, $positions)) {
                $headerErrors[] = "Duplicate column '{$header}'.";
            } else {
                $positions[$header] = $position;
            }
        }
        foreach (self::HEADERS as $required) {
            if (!array_key_exists($required, $positions)) {
                $headerErrors[] = "Missing column '{$required}'.";
            }
        }
        if ($headerErrors) {
            fclose($stream);
            throw ValidationException::withMessages(['file' => implode(' ', $headerErrors).' Download the template for the exact five columns.']);
        }

        $rows = [];
        while (($values = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $values = array_map(fn ($value) => trim((string) ($value ?? '')), $values);
            if ($values === [] || implode('', $values) === '') {
                continue;
            }

            $row = ['line_number' => count($rows) + 2];
            foreach (self::HEADERS as $header) {
                $row[$header] = $values[$positions[$header]] ?? '';
            }
            // Malformed rows with unquoted extra commas must not be silently dropped.
            if (count($values) > count($headers)) {
                $row['parse_error'] = 'This row has more values than the five documented columns.';
            }

            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                fclose($stream);
                throw ValidationException::withMessages(['file' => 'The CSV contains more than '.self::MAX_ROWS.' data rows. Split it into smaller files.']);
            }
        }
        fclose($stream);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The CSV has headers but no data rows.']);
        }

        return [
            'original_name' => $file->getClientOriginalName(),
            'file_hash' => hash('sha256', $contents),
            'rows' => $rows,
        ];
    }

    /**
     * Validate every row and resolve current accounts, classes and enrollments.
     * Nothing is written here.
     */
    public function inspect(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['student_number'] = trim((string) ($row['student_number'] ?? ''));
            $row['name'] = trim((string) ($row['name'] ?? ''));
            $row['email'] = mb_strtolower(trim((string) ($row['email'] ?? '')));
            $row['class_code'] = trim((string) ($row['class_code'] ?? ''));
            $row['enrollment_status'] = mb_strtolower(trim((string) ($row['enrollment_status'] ?? '')));
            $row['errors'] = array_values(array_filter((array) ($row['errors'] ?? [])));
            $row['warnings'] = array_values(array_filter((array) ($row['warnings'] ?? [])));
            $row['planned_action'] = null;
            $row['student_id'] = null;
            $row['class_id'] = null;
            $row['result'] = null;
            $row['result_message'] = null;

            if (!empty($row['parse_error'])) {
                $row['errors'][] = $row['parse_error'];
            }
            if ($row['student_number'] === '') {
                $row['errors'][] = 'Student number is required.';
            } elseif (mb_strlen($row['student_number']) > 255) {
                $row['errors'][] = 'Student number must be 255 characters or fewer.';
            } elseif (preg_match('/[\x00-\x1F\x7F]/', $row['student_number'])) {
                $row['errors'][] = 'Student number contains a control character.';
            }
            if ($row['name'] === '') {
                $row['errors'][] = 'Name is required.';
            } elseif (mb_strlen($row['name']) > 255) {
                $row['errors'][] = 'Name must be 255 characters or fewer.';
            } elseif (preg_match('/[\x00-\x1F\x7F]/', $row['name'])) {
                $row['errors'][] = 'Name contains a control character.';
            }
            if ($row['email'] === '') {
                $row['errors'][] = 'Email is required.';
            } elseif (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                $row['errors'][] = 'Email is not valid.';
            } elseif (mb_strlen($row['email']) > 255) {
                $row['errors'][] = 'Email must be 255 characters or fewer.';
            }
            if ($row['class_code'] !== '' && mb_strlen($row['class_code']) > 64) {
                $row['errors'][] = 'Class code must be 64 characters or fewer.';
            }
            if ($row['class_code'] !== '' && preg_match('/[\x00-\x1F\x7F]/', $row['class_code'])) {
                $row['errors'][] = 'Class code contains a control character.';
            }
            if ($row['enrollment_status'] !== '' && !in_array($row['enrollment_status'], self::STATUSES, true)) {
                $row['errors'][] = 'Enrollment status must be active, completed, dropped, or blank.';
            }
        }
        unset($row);

        // A file must not contain two different identities for one number/email.
        $numbers = [];
        $emails = [];
        foreach ($rows as $index => $row) {
            if ($row['student_number'] !== '') {
                $numbers[$row['student_number']][$index] = ['email' => $row['email'], 'name' => $row['name']];
            }
            if ($row['email'] !== '') {
                $emails[$row['email']][$index] = $row['student_number'];
            }
        }
        foreach ($numbers as $number => $entries) {
            $uniqueEmails = collect($entries)->pluck('email')->filter()->unique();
            $uniqueNames = collect($entries)->pluck('name')->filter()->unique(fn ($name) => mb_strtolower($name));
            if ($uniqueEmails->count() > 1) {
                foreach (array_keys($entries) as $index) {
                    $rows[$index]['errors'][] = 'This student number appears with different email addresses in the file.';
                }
            }
            if ($uniqueNames->count() > 1) {
                foreach (array_keys($entries) as $index) {
                    $rows[$index]['errors'][] = 'This student number appears with different names in the file.';
                }
            }
        }
        foreach ($emails as $email => $entries) {
            if (collect($entries)->filter()->unique()->count() > 1) {
                foreach (array_keys($entries) as $index) {
                    $rows[$index]['errors'][] = 'This email address appears with different student numbers in the file.';
                }
            }
        }

        $pairs = [];
        foreach ($rows as $index => $row) {
            if ($row['student_number'] === '' || $row['class_code'] === '') {
                continue;
            }
            $key = $row['student_number']."\0".mb_strtolower($row['class_code']);
            if (array_key_exists($key, $pairs)) {
                $rows[$index]['errors'][] = 'Duplicate row for the same student and class.';
                $rows[$pairs[$key]]['errors'][] = 'Duplicate row for the same student and class.';
            } else {
                $pairs[$key] = $index;
            }
        }

        $accounts = [];
        foreach ($rows as $index => $row) {
            if ($row['student_number'] === '' || $row['email'] === '') {
                continue;
            }
            $key = $row['student_number'];
            if (!array_key_exists($key, $accounts)) {
                $accounts[$key] = $this->resolveAccount($row);
            }
            $account = $accounts[$key];
            $row['errors'] = array_merge($row['errors'], $account['errors']);
            $row['warnings'] = array_merge($row['warnings'], $account['warnings']);
            if ($account['user']) {
                $row['student_id'] = $account['user']->id;
                if (mb_strtolower($account['user']->name) !== mb_strtolower($row['name'])) {
                    $row['warnings'][] = 'Existing account name differs; the account name will not be changed by import.';
                }
                if ($row['class_code'] !== '') {
                    $classroom = $this->resolveClass($row['class_code'], $row['errors'], $row['warnings']);
                    if ($classroom) {
                        $row['class_id'] = $classroom->id;
                        $enrollment = Enrollment::where('class_id', $classroom->id)
                            ->where('student_id', $account['user']->id)->first();
                        if (!$enrollment) {
                            $row['planned_action'] = 'enroll_existing';
                        } elseif ($row['enrollment_status'] === '' || $enrollment->status === $row['enrollment_status']) {
                            $row['planned_action'] = 'noop';
                            $row['warnings'][] = "Already enrolled with status {$enrollment->status}.";
                        } else {
                            $row['planned_action'] = 'update_status';
                            $row['warnings'][] = "Enrollment status will change from {$enrollment->status} to {$row['enrollment_status']}.";
                        }
                    }
                } else {
                    $row['planned_action'] = 'noop';
                    $row['warnings'][] = 'No class code supplied; only the existing account is checked.';
                }
            } else {
                if ($row['class_code'] !== '') {
                    $classroom = $this->resolveClass($row['class_code'], $row['errors'], $row['warnings']);
                    if ($classroom) {
                        $row['class_id'] = $classroom->id;
                        $row['planned_action'] = 'provision_and_enroll';
                    }
                } else {
                    $row['planned_action'] = 'provision';
                    $row['warnings'][] = 'No class code supplied; the account will be provisioned without enrollment.';
                }
            }

            $rows[$index] = $row;
            unset($account);
        }

        foreach ($rows as &$row) {
            $row['errors'] = array_values(array_unique($row['errors']));
            $row['warnings'] = array_values(array_unique($row['warnings']));
            if ($row['errors']) {
                $row['planned_action'] = null;
            }
            unset($row['account_key']);
        }
        unset($row);

        return $rows;
    }

    private function resolveAccount(array $row): array
    {
        $errors = [];
        $warnings = [];
        $byNumber = User::where('student_number', $row['student_number'])->first();
        $byEmailMatches = User::whereRaw('lower(email) = ?', [$row['email']])->get();

        if ($byEmailMatches->count() > 1) {
            return ['user' => null, 'errors' => ['Multiple accounts differ only by email case; resolve them in People first.'], 'warnings' => []];
        }
        $byEmail = $byEmailMatches->first();

        if ($byNumber && $byNumber->role !== 'student') {
            $errors[] = 'This student number belongs to a non-student account.';
        }
        if ($byEmail && $byEmail->role !== 'student') {
            $errors[] = 'This email belongs to a non-student account.';
        }
        if ($byNumber && $byEmail && $byNumber->id !== $byEmail->id) {
            $errors[] = 'Student number and email belong to different accounts.';
        }

        $existing = $byNumber ?? $byEmail;
        if ($existing && $existing->role === 'student') {
            if ($byNumber && mb_strtolower($existing->email) !== $row['email']) {
                $errors[] = 'This student number already belongs to a different email address. Correct the CSV or update the account in People.';
            }
            if ($byEmail && $existing->student_number !== $row['student_number']) {
                $errors[] = 'This email already belongs to a different student number.';
            }
            if (!$existing->is_active) {
                $warnings[] = 'Existing account is inactive; no activation link is issued by import. Use Generate link in People if needed.';
            }
        }

        return ['user' => $existing, 'errors' => $errors, 'warnings' => $warnings];
    }

    private function resolveClass(string $code, array &$errors, array &$warnings): ?Classroom
    {
        $matches = Classroom::whereRaw('lower(code) = ?', [mb_strtolower($code)])->get();
        if ($matches->isEmpty()) {
            $errors[] = "Class code '{$code}' was not found.";
            return null;
        }
        if ($matches->count() > 1) {
            $errors[] = "Class code '{$code}' matches more than one class; resolve the duplicate first.";
            return null;
        }
        $classroom = $matches->first();
        if (!$classroom->semester_id) {
            $warnings[] = 'Class has no resolved semester. Enrollment is allowed, but gradebook terms need an admin fix.';
        }
        return $classroom;
    }

    public function persistPreview(User $admin, array $parsed, array $rows): RosterImportBatch
    {
        return DB::transaction(function () use ($admin, $parsed, $rows) {
            $batch = RosterImportBatch::create([
                'admin_id' => $admin->id,
                'original_name' => $parsed['original_name'],
                'file_hash' => $parsed['file_hash'],
                'status' => 'previewed',
                'total_rows' => count($rows),
                'valid_rows' => collect($rows)->where(fn ($row) => empty($row['errors']))->count(),
                'error_rows' => collect($rows)->where(fn ($row) => !empty($row['errors']))->count(),
                'previewed_at' => now(),
            ]);

            foreach ($rows as $row) {
                RosterImportRow::create([
                    'batch_id' => $batch->id,
                    'line_number' => $row['line_number'],
                    'student_number' => $row['student_number'] ?: null,
                    'name' => $row['name'] ?: null,
                    'email' => $row['email'] ?: null,
                    'class_code' => $row['class_code'] ?: null,
                    'enrollment_status' => $row['enrollment_status'] ?: null,
                    'planned_action' => $row['planned_action'],
                    'student_id' => $row['student_id'],
                    'class_id' => $row['class_id'],
                    'errors' => $row['errors'] ?: null,
                    'warnings' => $row['warnings'] ?: null,
                    'parse_error' => $row['parse_error'] ?? null,
                ]);
            }

            return $batch;
        });
    }

    /**
     * Confirm a preview. Returns 'committed', 'already_committed' or 'blocked'.
     *
     * @return array{status: string, batch: RosterImportBatch, tokens: array<int, string>}
     */
    public function confirm(RosterImportBatch $batch, User $admin): array
    {
        return DB::transaction(function () use ($batch, $admin) {
            $lockedBatch = RosterImportBatch::whereKey($batch->id)
                ->where('admin_id', $admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBatch->status === 'committed') {
                return ['status' => 'already_committed', 'batch' => $lockedBatch, 'tokens' => []];
            }
            if ($lockedBatch->status !== 'previewed') {
                abort(422, 'This import batch cannot be confirmed.');
            }

            $rows = $this->storedRows($lockedBatch);
            $inspected = $this->inspect($rows);
            if ($this->hasErrors($inspected)) {
                $this->persistInspection($lockedBatch, $inspected);
                return ['status' => 'blocked', 'batch' => $lockedBatch->fresh(), 'tokens' => []];
            }

            // Serialize class-level import decisions with other imports.
            $classIds = collect($inspected)->pluck('class_id')->filter()->unique()->sort()->values();
            $classes = Classroom::whereIn('id', $classIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($classes->count() !== $classIds->count()) {
                $inspected = $this->inspect($rows);
                $this->persistInspection($lockedBatch, $inspected);
                return ['status' => 'blocked', 'batch' => $lockedBatch->fresh(), 'tokens' => []];
            }

            // Lock existing students. New accounts are protected by unique constraints.
            $studentIds = collect($inspected)->pluck('student_id')->filter()->unique()->sort()->values();
            User::whereIn('id', $studentIds)->orderBy('id')->lockForUpdate()->get();

            // Recheck after locks; another request may have changed a roster row.
            $inspected = $this->inspect($rows);
            if ($this->hasErrors($inspected)) {
                $this->persistInspection($lockedBatch, $inspected);
                return ['status' => 'blocked', 'batch' => $lockedBatch->fresh(), 'tokens' => []];
            }

            $tokens = [];
            $groups = collect($inspected)->groupBy('student_number')->sortBy(fn ($group) => $group->first()['line_number']);
            foreach ($groups as $number => $group) {
                $first = $group->first();
                $user = $first['student_id'] ? User::whereKey($first['student_id'])->first() : null;
                if ($user) {
                    $this->assertStudentIdentity($user, $first);
                } else {
                    // A concurrent request may have provisioned this identity after inspection.
                    $user = User::where('student_number', $number)->lockForUpdate()->first();
                    if (!$user) {
                        $byEmail = User::whereRaw('lower(email) = ?', [$first['email']])->lockForUpdate()->first();
                        if ($byEmail) {
                            $this->assertStudentIdentity($byEmail, $first);
                            $user = $byEmail;
                        }
                    }
                }

                $createdNow = false;
                if ($user) {
                    $this->assertStudentIdentity($user, $first);
                    if (mb_strtolower($user->email) !== $first['email']) {
                        abort(422, 'Roster changed while confirming. Preview the corrected file again.');
                    }
                } else {
                    ['user' => $user, 'token' => $token] = $this->provisionAccount->execute(
                        $first['name'],
                        $first['email'],
                        'student',
                        $first['student_number'],
                    );
                    $tokens[$user->id] = $token;
                    $createdNow = true;
                }

                foreach ($group as $row) {
                    $classroom = $row['class_id'] ? $classes->get($row['class_id']) : null;
                    $result = 'nochange';
                    $message = 'Account already existed; no change.';

                    if ($classroom) {
                        $enrollment = Enrollment::where('class_id', $classroom->id)
                            ->where('student_id', $user->id)
                            ->lockForUpdate()
                            ->first();
                        if (!$enrollment) {
                            $status = $row['enrollment_status'] ?: 'active';
                            Enrollment::create([
                                'class_id' => $classroom->id,
                                'student_id' => $user->id,
                                'status' => $status,
                            ]);
                            $result = 'enrolled';
                            $message = ($createdNow ? 'Account provisioned and ' : 'Existing account ')."enrolled with status {$status}.";
                        } elseif ($row['enrollment_status'] !== '' && $enrollment->status !== $row['enrollment_status']) {
                            $old = $enrollment->status;
                            $enrollment->update(['status' => $row['enrollment_status']]);
                            $result = 'status_updated';
                            $message = "Enrollment status changed from {$old} to {$row['enrollment_status']}.";
                        } else {
                            $message = "No change; already enrolled with status {$enrollment->status}.";
                        }
                    } elseif ($createdNow) {
                        $result = 'provisioned';
                        $message = 'Account provisioned without a class enrollment.';
                    }

                    if ($createdNow && $row['line_number'] !== $first['line_number']) {
                        $message = 'Account was provisioned once for this import. '.$message;
                    }

                    RosterImportRow::whereKey($row['id'])->update([
                        'student_id' => $user->id,
                        'class_id' => $classroom?->id,
                        'planned_action' => $row['planned_action'],
                        'result' => $result,
                        'result_message' => $message,
                        'errors' => null,
                        'warnings' => $row['warnings'] ?: null,
                    ]);
                }
            }

            $lockedBatch->update([
                'status' => 'committed',
                'committed_at' => now(),
                'valid_rows' => $lockedBatch->total_rows,
                'error_rows' => 0,
            ]);

            return ['status' => 'committed', 'batch' => $lockedBatch->fresh(), 'tokens' => $tokens];
        });
    }

    private function storedRows(RosterImportBatch $batch): array
    {
        return $batch->rows()->orderBy('line_number')->get()->map(fn (RosterImportRow $row) => [
            'id' => $row->id,
            'line_number' => $row->line_number,
            'student_number' => $row->student_number,
            'name' => $row->name,
            'email' => $row->email,
            'class_code' => $row->class_code,
            'enrollment_status' => $row->enrollment_status,
            'parse_error' => $row->parse_error,
        ])->all();
    }

    private function persistInspection(RosterImportBatch $batch, array $rows): void
    {
        foreach ($rows as $row) {
            RosterImportRow::whereKey($row['id'])->update([
                'planned_action' => $row['planned_action'],
                'student_id' => $row['student_id'],
                'class_id' => $row['class_id'],
                'errors' => $row['errors'] ?: null,
                'warnings' => $row['warnings'] ?: null,
            ]);
        }
        $batch->update([
            'valid_rows' => collect($rows)->where(fn ($row) => empty($row['errors']))->count(),
            'error_rows' => collect($rows)->where(fn ($row) => !empty($row['errors']))->count(),
        ]);
    }

    private function hasErrors(array $rows): bool
    {
        return collect($rows)->contains(fn ($row) => !empty($row['errors']));
    }

    private function assertStudentIdentity(User $user, array $row): void
    {
        if ($user->role !== 'student'
            || $user->student_number !== $row['student_number']
            || mb_strtolower($user->email) !== $row['email']) {
            abort(422, 'Roster changed while confirming. Preview the corrected file again.');
        }
    }
}
