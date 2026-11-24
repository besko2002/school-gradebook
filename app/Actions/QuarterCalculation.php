<?php

namespace App\Actions;

use App\Models\{Assessment, QuarterGradebook};

class QuarterCalculation
{
    public const POLICY = [
        'version' => 1, 'formula' => 'sum(category earned / possible * category weight)',
        'empty_categories' => 'Positive weight requires assessment points; zero-weight categories contribute zero.',
        'missing' => 'All roster scores required, including zero-weight assessments; zero is graded.',
        'precision' => 'BCMath decimal arithmetic, 16 fractional digits; round total half-up to two decimals.',
        'semester' => 'Equal mean of unrounded quarter totals, then half-up to two decimals. All semester quarters required with identical rosters.',
    ];

    public static function rounded(string $number): string
    {
        return bcadd($number, '0.005', 2);
    }

    public function calculate(QuarterGradebook $book): array
    {
        $assessments = $book->assessments()->with('grades')->orderBy('id')->get();
        $names = \App\Models\User::whereIn('id', $book->roster)->pluck('name', 'id');
        $results = [];
        foreach ($book->roster as $studentId) {
            $categories = [];
            $total = '0';
            foreach (Assessment::CATEGORIES as $category => $label) {
                $items = $assessments->where('category', $category);
                $possible = (int) $items->sum('max_score');
                $earned = 0;
                $missing = 0;
                $scores = [];
                foreach ($items as $item) {
                    $grade = $item->grades->firstWhere('student_id', $studentId);
                    if (!$grade || $grade->score === null) $missing++;
                    else $earned += $grade->score;
                    $scores[] = ['assessment_id' => $item->id, 'title' => $item->title, 'score' => $grade?->score, 'max_score' => $item->max_score];
                }
                $weight = (int) ($book->weights[$category] ?? 0);
                $percentage = $possible ? bcdiv((string) ($earned * 100), (string) $possible, 16) : '0';
                $contribution = $possible ? bcdiv((string) ($earned * $weight), (string) $possible, 16) : '0';
                $total = bcadd($total, $contribution, 16);
                $categories[$category] = compact('label', 'earned', 'possible', 'missing', 'weight', 'percentage', 'contribution', 'scores');
            }
            $results[(string) $studentId] = ['student_id' => $studentId, 'name' => $names[$studentId] ?? 'Student',
                'categories' => $categories, 'unrounded' => $total, 'grade' => self::rounded($total)];
        }
        return $results;
    }
}
