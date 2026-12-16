<?php

namespace App\Actions;

use App\Models\Classroom;
use App\Models\GradingScale;
use App\Models\Semester;
use App\Models\SemesterPublication;
use App\Models\User;
use App\Support\PublishedResults;

class AcademicStanding
{
    /**
     * Resolve grading scale bands ordered from highest minimum percentage to lowest.
     * Falls back to the built-in 4.0 A/B/C/D/F scale when no DB scale rows are seeded.
     *
     * @return array<int, array{letter: string, min_percentage: string, max_percentage: string, gpa_points: string}>
     */
    public static function bands(?string $scaleName = null): array
    {
        $query = GradingScale::query()->orderByDesc('min_percentage')->orderBy('sort_order');
        if ($scaleName !== null) {
            $query->where('name', $scaleName);
        } else {
            $query->where('is_default', true);
        }

        $rows = $query->get();

        if ($rows->isEmpty()) {
            return array_map(fn (array $band) => [
                'letter' => $band['letter'],
                'min_percentage' => $band['min_percentage'],
                'max_percentage' => $band['max_percentage'],
                'gpa_points' => $band['gpa_points'],
            ], GradingScale::DEFAULT_BANDS);
        }

        return $rows->map(fn (GradingScale $scale) => [
            'letter' => $scale->letter,
            'min_percentage' => self::decimal((string) $scale->min_percentage, 2),
            'max_percentage' => self::decimal((string) $scale->max_percentage, 2),
            'gpa_points' => self::decimal((string) $scale->gpa_points, 2),
        ])->all();
    }

    /**
     * Map a percentage grade (0-100+) to letter grade and 4.0 GPA points using exact BCMath.
     *
     * @return array{percentage: string, letter: string, gpa_points: string}
     */
    public static function forPercentage(string|int|float $percentage, ?string $scaleName = null): array
    {
        $normalized = self::roundHalfUp(self::normalizeNumber($percentage), 2);
        $bands = self::bands($scaleName);

        foreach ($bands as $band) {
            if (bccomp($normalized, $band['min_percentage'], 4) >= 0) {
                return [
                    'percentage' => $normalized,
                    'letter' => $band['letter'],
                    'gpa_points' => self::decimal($band['gpa_points'], 2),
                ];
            }
        }

        $lowest = end($bands);

        return [
            'percentage' => $normalized,
            'letter' => $lowest ? $lowest['letter'] : 'F',
            'gpa_points' => $lowest ? self::decimal($lowest['gpa_points'], 2) : '0.00',
        ];
    }

    /**
     * Compute credit-weighted GPA and standing across multiple courses with BCMath precision.
     *
     * @param  array<int, array{grade: string|int|float, credit_hours?: string|int|float|null, gpa_points?: string|int|float|null}>  $courses
     * @return array{
     *   course_count: int,
     *   total_credits: string,
     *   quality_points: string,
     *   gpa: ?string,
     *   average_percentage: ?string,
     *   standing: string
     * }
     */
    public static function weightedGpa(array $courses, ?string $scaleName = null): array
    {
        $totalCredits = '0';
        $qualityPoints = '0';
        $weightedPercentage = '0';
        $counted = 0;

        foreach ($courses as $course) {
            if (!isset($course['grade']) || $course['grade'] === '') {
                continue;
            }

            $credits = isset($course['credit_hours']) && $course['credit_hours'] !== null && bccomp(self::normalizeNumber($course['credit_hours']), '0', 4) > 0
                ? self::normalizeNumber($course['credit_hours'])
                : '1.00';

            $gradeValue = self::normalizeNumber($course['grade']);
            $gpaPoints = isset($course['gpa_points']) && $course['gpa_points'] !== null
                ? self::normalizeNumber($course['gpa_points'])
                : self::forPercentage($gradeValue, $scaleName)['gpa_points'];

            $totalCredits = bcadd($totalCredits, $credits, 16);
            $qualityPoints = bcadd($qualityPoints, bcmul($gpaPoints, $credits, 16), 16);
            $weightedPercentage = bcadd($weightedPercentage, bcmul($gradeValue, $credits, 16), 16);
            $counted++;
        }

        if ($counted === 0 || bccomp($totalCredits, '0', 16) <= 0) {
            return [
                'course_count' => 0,
                'total_credits' => '0.00',
                'quality_points' => '0.00',
                'gpa' => null,
                'average_percentage' => null,
                'standing' => 'No Completed Credits',
            ];
        }

        $gpa = self::roundHalfUp(bcdiv($qualityPoints, $totalCredits, 16), 2);
        $avgPercentage = self::roundHalfUp(bcdiv($weightedPercentage, $totalCredits, 16), 2);

        return [
            'course_count' => $counted,
            'total_credits' => self::roundHalfUp($totalCredits, 2),
            'quality_points' => self::roundHalfUp($qualityPoints, 2),
            'gpa' => $gpa,
            'average_percentage' => $avgPercentage,
            'standing' => self::standingLabel($gpa),
        ];
    }

    /**
     * Compute term (when $semester is provided) or cumulative GPA for a student across
     * all published semester report cards, respecting append-only grade corrections.
     *
     * @return array{
     *   course_count: int,
     *   total_credits: string,
     *   quality_points: string,
     *   gpa: ?string,
     *   average_percentage: ?string,
     *   standing: string
     * }
     */
    public static function forStudent(User $student, ?Semester $semester = null, ?string $scaleName = null): array
    {
        $query = SemesterPublication::query()
            ->whereRaw('jsonb_exists(snapshot->\'results\', ?)', [(string) $student->id])
            ->orderBy('semester_id')
            ->orderBy('class_id');

        if ($semester !== null) {
            $query->where('semester_id', $semester->id);
        }

        $publications = $query->get();
        $creditsByClass = Classroom::whereIn('id', $publications->pluck('class_id')->unique())
            ->pluck('credit_hours', 'id');

        $courses = [];
        foreach ($publications as $publication) {
            $snapshot = PublishedResults::semesterSnapshot($publication);
            $entry = $snapshot['results'][(string) $student->id] ?? null;
            if (!$entry || !isset($entry['grade'])) {
                continue;
            }

            $courses[] = [
                'grade' => $entry['grade'],
                'credit_hours' => $creditsByClass[$publication->class_id] ?? '1.00',
            ];
        }

        return self::weightedGpa($courses, $scaleName);
    }

    public static function standingLabel(string $gpa): string
    {
        if (bccomp($gpa, '3.50', 2) >= 0) {
            return "Dean's List";
        }
        if (bccomp($gpa, '2.00', 2) >= 0) {
            return 'Good Standing';
        }
        if (bccomp($gpa, '1.00', 2) >= 0) {
            return 'Academic Watch';
        }

        return 'Academic Probation';
    }

    public static function roundHalfUp(string $number, int $scale = 2): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';
        if (bccomp($number, '0', 16) < 0) {
            return bcsub($number, $half, $scale);
        }

        return bcadd($number, $half, $scale);
    }

    private static function decimal(string $number, int $scale = 2): string
    {
        return bcadd(self::normalizeNumber($number), '0', $scale);
    }

    private static function normalizeNumber(string|int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return number_format($value, 16, '.', '');
        }

        $trimmed = trim($value);
        if ($trimmed === '' || !is_numeric($trimmed)) {
            return '0';
        }

        return $trimmed;
    }
}
