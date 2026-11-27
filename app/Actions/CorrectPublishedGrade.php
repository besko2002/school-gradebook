<?php

namespace App\Actions;

use App\Models\{Classroom, QuarterCorrectionRevision, QuarterGradebook, QuarterPublication, SemesterCorrectionRevision, SemesterPublication, User};
use App\Support\PublishedResults;
use Illuminate\Support\Facades\DB;

/**
 * Correct one student's published quarter result from corrected source scores.
 *
 * The original quarter and semester snapshots stay untouched. The calculation
 * uses the frozen weights, maximums and policy already recorded in the snapshot,
 * then appends a revision. If a semester card already exists, its per-student
 * entry is revised in the same transaction so every reader sees one consistent
 * result. Original source grade rows also stay untouched; the revision is the
 * authoritative correction record.
 */
class CorrectPublishedGrade
{
    public function correct(
        QuarterPublication $publication,
        User $student,
        array $scores,
        string $reason,
        User $actor,
    ): QuarterCorrectionRevision {
        return DB::transaction(function () use ($publication, $student, $scores, $reason, $actor) {
            $bookReference = QuarterGradebook::whereKey($publication->quarter_gradebook_id)->firstOrFail();
            $classroom = Classroom::whereKey($bookReference->class_id)->lockForUpdate()->firstOrFail();
            $book = QuarterGradebook::whereKey($bookReference->id)->lockForUpdate()->firstOrFail();
            $lockedPublication = QuarterPublication::whereKey($publication->id)->lockForUpdate()->firstOrFail();
            $lockedStudent = User::whereKey($student->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $actor->role === 'admin'
                || ($actor->role === 'teacher' && $classroom->teacher_id === $actor->id),
                403,
                'Only the currently assigned teacher or an administrator can correct a published result.'
            );
            abort_unless($lockedStudent->role === 'student', 422, 'Published results can be corrected only for student accounts.');

            $base = $lockedPublication->snapshot;
            $key = (string) $lockedStudent->id;
            abort_unless(isset($base['results'][$key]), 422, 'This student is not in the published quarter snapshot.');

            $currentSnapshot = PublishedResults::quarterSnapshot($lockedPublication);
            $current = $currentSnapshot['results'][$key] ?? $base['results'][$key];
            $expected = [];
            foreach ($current['categories'] as $category) {
                foreach ($category['scores'] as $item) {
                    $expected[(int) $item['assessment_id']] = (int) $item['max_score'];
                }
            }

            $input = [];
            foreach ($scores as $assessmentId => $score) {
                $id = (int) $assessmentId;
                abort_unless(array_key_exists($id, $expected), 422, 'A score refers to an assessment outside this published quarter.');
                abort_unless(is_numeric($score) && (int) $score == $score, 422, 'Scores must be whole numbers.');
                $input[$id] = (int) $score;
                abort_if($input[$id] < 0 || $input[$id] > $expected[$id], 422, 'A corrected score is outside its published maximum.');
            }
            abort_unless(count($input) === count($expected), 422, 'Enter a corrected score for every published assessment, including zero-weight categories.');

            $existingScores = [];
            foreach ($current['categories'] as $category) {
                foreach ($category['scores'] as $item) {
                    $existingScores[(int) $item['assessment_id']] = $item['score'];
                }
            }
            $changes = [];
            foreach ($expected as $id => $max) {
                if ($existingScores[$id] !== $input[$id]) {
                    $changes[] = [
                        'assessment_id' => $id,
                        'old_score' => $existingScores[$id],
                        'new_score' => $input[$id],
                        'max_score' => $max,
                    ];
                }
            }
            abort_if($changes === [], 422, 'No score changes were provided.');

            $newResult = $current;
            $total = '0';
            foreach ($newResult['categories'] as &$category) {
                $earned = 0;
                $possible = (int) $category['possible'];
                foreach ($category['scores'] as &$item) {
                    $item['score'] = $input[(int) $item['assessment_id']];
                    $earned += $item['score'];
                }
                unset($item);
                $weight = (int) $category['weight'];
                $category['earned'] = $earned;
                $category['possible'] = $possible;
                $category['missing'] = 0;
                $category['percentage'] = $possible ? bcdiv((string) ($earned * 100), (string) $possible, 16) : '0';
                $category['contribution'] = $possible ? bcdiv((string) ($earned * $weight), (string) $possible, 16) : '0';
                $total = bcadd($total, $category['contribution'], 16);
            }
            unset($category);

            $number = ((int) QuarterCorrectionRevision::where('quarter_publication_id', $lockedPublication->id)->max('revision_number')) + 1;
            $newResult['unrounded'] = $total;
            $newResult['grade'] = QuarterCalculation::rounded($total);
            $newResult['correction'] = [
                'revision' => $number,
                'corrected_at' => now()->toIso8601String(),
            ];

            $newSnapshot = $currentSnapshot;
            $newSnapshot['results'][$key] = $newResult;

            $revision = QuarterCorrectionRevision::create([
                'quarter_publication_id' => $lockedPublication->id,
                'student_id' => $lockedStudent->id,
                'revision_number' => $number,
                'reason' => trim($reason),
                'previous_result' => $current,
                'result' => $newResult,
                'changes' => $changes,
                'snapshot' => $newSnapshot,
                'corrected_by' => $actor->id,
                'corrected_at' => now(),
            ]);

            // A semester card is a separate immutable snapshot. Revise exactly the
            // affected student's entry so linked guardians and the student stay
            // consistent without rewriting anyone else's published card.
            $semesterPublication = SemesterPublication::where('class_id', $classroom->id)
                ->where('semester_id', $base['semester_id'])
                ->lockForUpdate()
                ->first();
            if ($semesterPublication) {
                $semesterSnapshot = PublishedResults::semesterSnapshot($semesterPublication);
                $semesterCurrent = $semesterSnapshot['results'][$key] ?? null;
                abort_unless($semesterCurrent, 422, 'The published semester card does not contain this student; no correction was saved.');
                $semesterPrevious = $semesterCurrent;

                $found = false;
                foreach ($semesterCurrent['quarters'] as &$quarter) {
                    if ((int) $quarter['publication_id'] === $lockedPublication->id) {
                        $quarter['grade'] = $newResult['grade'];
                        $quarter['unrounded'] = $newResult['unrounded'];
                        $quarter['categories'] = $newResult['categories'];
                        $quarter['correction'] = $newResult['correction'];
                        $found = true;
                    }
                }
                unset($quarter);
                abort_unless($found, 422, 'The published semester card does not reference this quarter; no correction was saved.');

                $sum = '0';
                foreach ($semesterCurrent['quarters'] as $quarter) {
                    $sum = bcadd($sum, $quarter['unrounded'], 16);
                }
                $semesterNumber = ((int) SemesterCorrectionRevision::where('semester_publication_id', $semesterPublication->id)->max('revision_number')) + 1;
                $semesterCurrent['unrounded'] = bcdiv($sum, (string) count($semesterCurrent['quarters']), 16);
                $semesterCurrent['grade'] = QuarterCalculation::rounded($semesterCurrent['unrounded']);
                $semesterCurrent['correction'] = [
                    'revision' => $semesterNumber,
                    'corrected_at' => now()->toIso8601String(),
                ];

                $semesterSnapshot['results'][$key] = $semesterCurrent;
                SemesterCorrectionRevision::create([
                    'semester_publication_id' => $semesterPublication->id,
                    'quarter_correction_revision_id' => $revision->id,
                    'student_id' => $lockedStudent->id,
                    'revision_number' => $semesterNumber,
                    'reason' => trim($reason),
                    'previous_result' => $semesterPrevious,
                    'result' => $semesterCurrent,
                    'snapshot' => $semesterSnapshot,
                    'corrected_by' => $actor->id,
                    'corrected_at' => now(),
                ]);
            }

            return $revision;
        });
    }
}
