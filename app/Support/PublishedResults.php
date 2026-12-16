<?php

namespace App\Support;

use App\Actions\AcademicStanding;
use App\Models\{QuarterCorrectionRevision, QuarterPublication, SemesterCorrectionRevision, SemesterPublication};

/**
 * Resolve the currently visible form of an immutable publication.
 *
 * The original publication row is never modified. Corrections are stored as
 * append-only revisions, and exactly the newest revision for each student is
 * projected over the base snapshot for display and for later semester
 * calculations. This prevents one student's correction from leaking into, or
 * being lost beside, another student's history.
 */
class PublishedResults
{
    public static function quarterSnapshot(QuarterPublication $publication): array
    {
        $snapshot = $publication->snapshot;
        $latest = QuarterCorrectionRevision::where('quarter_publication_id', $publication->id)
            ->orderByDesc('revision_number')
            ->get()
            ->unique('student_id');

        foreach ($latest as $revision) {
            $key = (string) $revision->student_id;
            if (isset($revision->snapshot['results'][$key])) {
                $snapshot['results'][$key] = $revision->snapshot['results'][$key];
            }
        }

        return $snapshot;
    }

    public static function quarterResult(QuarterPublication $publication, int $studentId): ?array
    {
        return self::quarterSnapshot($publication)['results'][(string) $studentId] ?? null;
    }

    public static function semesterSnapshot(SemesterPublication $publication): array
    {
        $snapshot = $publication->snapshot;
        $latest = SemesterCorrectionRevision::where('semester_publication_id', $publication->id)
            ->orderByDesc('revision_number')
            ->get()
            ->unique('student_id');

        foreach ($latest as $revision) {
            $key = (string) $revision->student_id;
            if (isset($revision->snapshot['results'][$key])) {
                $snapshot['results'][$key] = $revision->snapshot['results'][$key];
            }
        }

        return $snapshot;
    }

    public static function letterGrade(string|int|float $percentage, ?string $scaleName = null): string
    {
        return AcademicStanding::forPercentage($percentage, $scaleName)['letter'];
    }

    public static function gpaPoints(string|int|float $percentage, ?string $scaleName = null): string
    {
        return AcademicStanding::forPercentage($percentage, $scaleName)['gpa_points'];
    }

    /**
     * @param  array<int, array{grade: string|int|float, credit_hours?: string|int|float|null, gpa_points?: string|int|float|null}>  $courses
     */
    public static function weightedGpa(array $courses, ?string $scaleName = null): array
    {
        return AcademicStanding::weightedGpa($courses, $scaleName);
    }
}
