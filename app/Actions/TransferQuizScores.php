<?php

namespace App\Actions;

use App\Models\{Assessment, QuarterGradebook, Quiz, User};
use Illuminate\Support\Facades\DB;

class TransferQuizScores
{
    public function execute(Quiz $quiz, QuarterGradebook $book, bool $import = false): array
    {
        return DB::transaction(function () use ($quiz, $book, $import) {
            abort_unless($quiz->class_id === $book->class_id, 422, 'Choose a quarter in the quiz’s class.');
            $books = app(QuarterGradebooks::class);
            $book = $books->lock($book);
            $books->validSemester($book);
            $quiz = Quiz::findOrFail($quiz->id);
            abort_unless($quiz->published_at, 422, 'Publish the quiz before transferring scores.');
            $maximum = count($quiz->questions);
            abort_unless($maximum > 0, 422, 'Quiz has no questions.');
            // The class lock serializes imports to different quarters as well as retries.
            $assessment = Assessment::where('source_quiz_id', $quiz->id)->lockForUpdate()->first();
            if ($assessment) {
                abort_unless($assessment->quarter_gradebook_id === $book->id, 422, 'This quiz is already linked to another quarter. Reuse its existing assessment.');
                abort_unless($assessment->class_id === $book->class_id && $assessment->status === 'draft'
                    && $assessment->category === 'quiz' && $assessment->max_score === $maximum, 422, 'Linked assessment is not an editable matching quiz assessment.');
            }
            $grades = $assessment?->grades()->with('student')->orderBy('student_id')->get();
            $roster = $grades ? $grades->pluck('student_id')->all() : $book->roster;
            abort_unless($roster, 422, 'Quarter roster is empty. Sync the draft roster first.');
            $attempts = $quiz->attempts()->orderBy('id')->lockForUpdate()->get()->keyBy('student_id');
            $names = User::whereIn('id', array_unique([...$roster, ...$attempts->keys()->all()]))->pluck('name', 'id');
            $rows = [];
            foreach ($roster as $id) {
                $grade = $grades?->firstWhere('student_id', $id);
                $attempt = $attempts->get($id);
                $released = $attempt && $attempt->submitted_at && $attempt->released_at && $attempt->score !== null;
                $score = $released ? $attempt->score : null;
                $eligible = false;
                if ($grade?->manual_score_at) $reason = 'Manual edit preserved';
                elseif ($grade?->imported_quiz_attempt_id) $reason = 'Already imported';
                elseif ($grade && $grade->score !== null) $reason = 'Existing score preserved';
                elseif (!$attempt) $reason = 'No attempt';
                elseif (!$released) $reason = 'Attempt not released';
                elseif ($score < 0 || $score > $maximum) $reason = 'Released score outside quiz maximum';
                else { $reason = $import ? 'Imported' : 'Would import'; $eligible = true; }
                $rows[] = ['student_id' => $id, 'name' => $names[$id], 'released_score' => $score,
                    'existing_score' => $grade?->score, 'reason' => $reason, 'eligible' => $eligible];
            }
            foreach ($attempts as $id => $attempt) {
                if (!in_array($id, $roster, true)) {
                    $rows[] = ['student_id' => $id, 'name' => $names[$id], 'released_score' => null,
                        'existing_score' => null, 'reason' => 'Not on assessment roster', 'eligible' => false];
                }
            }
            $eligibleRows = count(array_filter($rows, fn (array $row) => $row['eligible']));
            // A first import is a no-op unless at least one current roster row can be filled.
            // This recheck also protects a preview that became stale before confirmation.
            if ($import && !$assessment && $eligibleRows > 0) {
                $assessment = $books->assessment($book, [
                    'title' => $quiz->title, 'category' => 'quiz', 'max_score' => $maximum, 'source_quiz_id' => $quiz->id,
                ]);
                $grades = $assessment->grades()->with('student')->orderBy('student_id')->get();
            }
            if ($import && $assessment) {
                foreach ($rows as $row) {
                    if (!$row['eligible']) continue;
                    $grade = $grades->firstWhere('student_id', $row['student_id']);
                    $attempt = $attempts->get($row['student_id']);
                    abort_unless($grade && $attempt, 409, 'Gradebook roster changed during import. Reload and try again.');
                    $assessment->grades()->whereKey($grade->id)->update([
                        'score' => $row['released_score'], 'graded_at' => now(), 'graded_by' => auth()->id(),
                        'imported_quiz_attempt_id' => $attempt->id,
                        'quiz_imported_at' => now()->toIso8601String(), 'quiz_imported_by' => auth()->id(),
                    ]);
                }
            }
            return compact('assessment', 'rows', 'maximum', 'book');
        });
    }
}
