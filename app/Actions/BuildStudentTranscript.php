<?php

namespace App\Actions;

use App\Models\Classroom;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\SemesterCorrectionRevision;
use App\Models\SemesterPublication;
use App\Models\TranscriptVerification;
use App\Models\User;
use App\Support\AttendanceSummary;
use App\Support\PublishedResults;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class BuildStudentTranscript
{
    /**
     * Return all semesters in which a student has at least one published semester report card.
     *
     * @return Collection<int, Semester>
     */
    public function availableSemesters(User $student): Collection
    {
        $semesterIds = SemesterPublication::query()
            ->whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $student->id])
            ->distinct()
            ->pluck('semester_id');

        if ($semesterIds->isEmpty()) {
            return collect();
        }

        return Semester::whereIn('id', $semesterIds)
            ->with('schoolYear')
            ->orderByDesc('start_date')
            ->orderBy('name')
            ->get();
    }

    /**
     * Build a multi-subject official transcript for a student in a semester,
     * applying append-only correction overlays and issuing a deterministic cryptographic verification proof.
     *
     * @return ?array<string, mixed>
     */
    public function forSemester(User $student, Semester $semester, ?string $scaleName = null): ?array
    {
        $semester->loadMissing('schoolYear');

        $publications = SemesterPublication::query()
            ->where('semester_id', $semester->id)
            ->whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $student->id])
            ->orderBy('class_id')
            ->orderBy('id')
            ->get();

        if ($publications->isEmpty()) {
            return null;
        }

        return $this->assemble(
            student: $student,
            publications: $publications,
            semester: $semester,
            schoolYear: $semester->schoolYear,
            termLabel: $semester->name,
            scaleName: $scaleName,
        );
    }

    /**
     * Build a multi-subject official transcript for a student across an entire school year.
     *
     * @return ?array<string, mixed>
     */
    public function forSchoolYear(User $student, SchoolYear $schoolYear, ?string $scaleName = null): ?array
    {
        $semesterIds = Semester::where('school_year_id', $schoolYear->id)->pluck('id');
        if ($semesterIds->isEmpty()) {
            return null;
        }

        $publications = SemesterPublication::query()
            ->whereIn('semester_id', $semesterIds)
            ->whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $student->id])
            ->orderBy('semester_id')
            ->orderBy('class_id')
            ->orderBy('id')
            ->get();

        if ($publications->isEmpty()) {
            return null;
        }

        return $this->assemble(
            student: $student,
            publications: $publications,
            semester: null,
            schoolYear: $schoolYear,
            termLabel: $schoolYear->name,
            scaleName: $scaleName,
        );
    }

    /**
     * @param  Collection<int, SemesterPublication>  $publications
     * @return array<string, mixed>
     */
    private function assemble(
        User $student,
        Collection $publications,
        ?Semester $semester,
        ?SchoolYear $schoolYear,
        string $termLabel,
        ?string $scaleName = null,
    ): array {
        $classrooms = Classroom::whereIn('id', $publications->pluck('class_id')->unique())
            ->with('teacher:id,name')
            ->get()
            ->keyBy('id');

        $latestRevisions = SemesterCorrectionRevision::whereIn('semester_publication_id', $publications->pluck('id'))
            ->where('student_id', $student->id)
            ->orderByDesc('revision_number')
            ->get()
            ->unique('semester_publication_id')
            ->keyBy('semester_publication_id');

        $courses = [];
        $publicationIds = [];
        $revisionIds = [];

        foreach ($publications as $publication) {
            $snapshot = PublishedResults::semesterSnapshot($publication);
            $entry = $snapshot['results'][(string) $student->id] ?? null;
            if (!$entry || !isset($entry['grade'])) {
                continue;
            }

            $classroom = $classrooms->get($publication->class_id);
            $creditHours = $classroom && $classroom->credit_hours !== null
                ? bcadd((string) $classroom->credit_hours, '0', 2)
                : '1.00';

            $band = AcademicStanding::forPercentage($entry['grade'], $scaleName);
            $revision = $latestRevisions->get($publication->id);

            $publicationIds[] = (int) $publication->id;
            if ($revision) {
                $revisionIds[] = (int) $revision->id;
            }

            $courses[] = [
                'publication_id' => (int) $publication->id,
                'revision_id' => $revision ? (int) $revision->id : 0,
                'revision_number' => $revision ? (int) $revision->revision_number : 0,
                'class_id' => (int) $publication->class_id,
                'class_code' => $classroom?->code ?? '—',
                'class_name' => $snapshot['class_name'] ?? $classroom?->name ?? 'Course',
                'semester_name' => $snapshot['semester_name'] ?? $termLabel,
                'teacher_name' => $classroom?->teacher?->name ?? '—',
                'credit_hours' => $creditHours,
                'grade' => $band['percentage'],
                'letter' => $band['letter'],
                'gpa_points' => $band['gpa_points'],
                'published_at' => $publication->published_at?->toIso8601String(),
                'corrected' => !empty($entry['correction']),
                'quarters' => array_map(fn (array $q) => [
                    'quarter_name' => $q['quarter_name'],
                    'grade' => $q['grade'],
                ], $entry['quarters'] ?? []),
            ];
        }

        $standing = AcademicStanding::weightedGpa($courses, $scaleName);
        $attendance = AttendanceSummary::forStudent(
            studentId: $student->id,
            classId: null,
            semesterId: $semester?->id,
        );

        // Deterministic canonical representation bound to immutable publication + revision IDs.
        $canonical = [
            'version' => 1,
            'student_id' => (int) $student->id,
            'semester_id' => $semester?->id,
            'school_year_id' => $schoolYear?->id,
            'courses' => array_map(fn (array $course) => [
                'publication_id' => $course['publication_id'],
                'revision_id' => $course['revision_id'],
                'class_id' => $course['class_id'],
                'grade' => $course['grade'],
                'credit_hours' => $course['credit_hours'],
                'letter' => $course['letter'],
                'gpa_points' => $course['gpa_points'],
            ], $courses),
            'gpa' => $standing['gpa'],
            'total_credits' => $standing['total_credits'],
        ];

        $digest = hash_hmac(
            'sha256',
            json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            (string) config('app.key'),
        );
        $code = 'TR-'.strtoupper(substr($digest, 0, 16));

        $metadata = [
            'student_initials' => self::initials($student->name),
            'student_number_masked' => self::maskStudentNumber($student->student_number),
            'term_label' => $termLabel,
            'school_year' => $schoolYear?->name,
            'course_count' => $standing['course_count'],
            'total_credits' => $standing['total_credits'],
            'gpa' => $standing['gpa'],
            'standing' => $standing['standing'],
            'publication_ids' => $publicationIds,
            'revision_ids' => $revisionIds,
        ];

        $verification = TranscriptVerification::firstOrCreate(
            ['digest' => $digest],
            [
                'code' => $code,
                'student_id' => $student->id,
                'semester_id' => $semester?->id,
                'school_year_id' => $schoolYear?->id,
                'metadata' => $metadata,
                'issued_at' => now(),
            ],
        );

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'student_number' => $student->student_number,
            ],
            'term' => [
                'semester_id' => $semester?->id,
                'semester_name' => $termLabel,
                'school_year_id' => $schoolYear?->id,
                'school_year_name' => $schoolYear?->name,
            ],
            'courses' => $courses,
            'standing' => $standing,
            'attendance' => $attendance,
            'verification' => [
                'code' => $verification->code,
                'digest' => $verification->digest,
                'issued_at' => $verification->issued_at->toIso8601String(),
                'url' => route('transcripts.verify', ['code' => $verification->code]),
            ],
        ];
    }

    public static function initials(string $name): string
    {
        $parts = Str::of(trim($name))
            ->explode(' ')
            ->filter()
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)).'.')
            ->take(3)
            ->implode(' ');

        return $parts !== '' ? $parts : 'S.';
    }

    public static function maskStudentNumber(?string $studentNumber): string
    {
        if (!$studentNumber) {
            return '—';
        }
        $length = strlen($studentNumber);
        if ($length <= 2) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', max(3, $length - 2)).substr($studentNumber, -2);
    }
}
