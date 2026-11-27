<?php

namespace App\Actions;

use App\Models\{Assessment, Classroom, Grade, Quarter, QuarterGradebook, QuarterPublication, SemesterPublication};
use App\Support\ClassAccess;
use App\Support\PublishedResults;
use Illuminate\Support\Facades\DB;

class QuarterGradebooks
{
    public function lock(QuarterGradebook $book, bool $editable = true): QuarterGradebook
    {
        $classroom = Classroom::whereKey($book->class_id)->lockForUpdate()->firstOrFail();
        ClassAccess::teacher(auth()->user(), $classroom);
        $locked = QuarterGradebook::whereKey($book->id)->lockForUpdate()->firstOrFail();
        if ($editable) abort_if($locked->publication()->exists(), 422, 'This quarter is published and immutable.');
        return $locked;
    }

    public function validSemester(QuarterGradebook $book): void
    {
        abort_unless($book->classroom->semester_id && $book->quarter->semester_id === $book->classroom->semester_id,
            422, 'Quarter must belong to the class semester. Ask an admin to resolve the class semester.');
    }

    public function roster(Classroom $classroom): array
    {
        return $classroom->enrollments()->where('status', 'active')->orderBy('student_id')->pluck('student_id')->all();
    }

    public function open(Classroom $classroom, Quarter $quarter): QuarterGradebook
    {
        return DB::transaction(function () use ($classroom, $quarter) {
            $classroom = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher(auth()->user(), $classroom);
            abort_unless($classroom->semester_id && $quarter->semester_id === $classroom->semester_id, 422, 'Quarter must belong to the class semester.');
            return QuarterGradebook::firstOrCreate(['class_id' => $classroom->id, 'quarter_id' => $quarter->id], [
                'weights' => ['general' => 100, 'quiz' => 0, 'project' => 0, 'exam' => 0],
                'roster' => $this->roster($classroom),
            ]);
        });
    }

    public function weights(QuarterGradebook $book, array $weights): void
    {
        DB::transaction(function () use ($book, $weights) {
            $locked = $this->lock($book);
            $this->validSemester($locked);
            abort_unless(array_sum($weights) === 100, 422, 'Category weights must total 100%.');
            $locked->update(['weights' => $weights]);
        });
    }

    public function syncRoster(QuarterGradebook $book): void
    {
        DB::transaction(function () use ($book) {
            $locked = $this->lock($book);
            $this->validSemester($locked);
            $roster = $this->roster($locked->classroom);
            foreach ($locked->assessments()->orderBy('id')->lockForUpdate()->get() as $assessment) {
                $assessment->grades()->whereNotIn('student_id', $roster)->delete();
                foreach ($roster as $id) $assessment->grades()->firstOrCreate(['student_id' => $id], ['score' => null]);
            }
            $locked->update(['roster' => $roster]);
        });
    }

    public function assessment(QuarterGradebook $book, array $data): Assessment
    {
        return DB::transaction(function () use ($book, $data) {
            $locked = $this->lock($book);
            $this->validSemester($locked);
            $assessment = Assessment::create([...$data, 'class_id' => $locked->class_id,
                'quarter_gradebook_id' => $locked->id, 'teacher_id' => auth()->id(), 'status' => 'draft']);
            foreach ($locked->roster as $studentId) Grade::create(['assessment_id' => $assessment->id, 'student_id' => $studentId, 'score' => null]);
            return $assessment;
        });
    }

    public function scores(Assessment $assessment, array $grades): void
    {
        DB::transaction(function () use ($assessment, $grades) {
            $locked = LockAssessment::handle($assessment, true);
            abort_unless($locked->quarter_gradebook_id && $locked->status === 'draft', 422, 'Not an editable quarter assessment.');
            $book = $locked->quarterGradebook;
            $this->validSemester($book);
            foreach ($grades as $entry) {
                abort_unless(in_array((int) $entry['student_id'], $book->roster, true), 422, 'Student is not on this quarter roster.');
                abort_if($entry['score'] !== null && ($entry['score'] < 0 || $entry['score'] > $locked->max_score), 422, 'Score outside assessment maximum.');
                $grade = $locked->grades()->where('student_id', $entry['student_id'])->firstOrFail();
                $score = $entry['score'] === null ? null : (int) $entry['score'];
                $changes = [
                    'score' => $score, 'graded_at' => now(), 'graded_by' => auth()->id(),
                ];
                if ($grade->score !== $score) $changes['manual_score_at'] = now()->toIso8601String();
                $locked->grades()->whereKey($grade->id)->update($changes);
            }
        });
    }

    public function updateAssessment(Assessment $assessment, array $data): void
    {
        DB::transaction(function () use ($assessment, $data) {
            $locked = LockAssessment::handle($assessment, true);
            abort_unless($locked->quarter_gradebook_id && $locked->status === 'draft', 422, 'Only draft quarter assessments can change.');
            if ($locked->source_quiz_id) {
                abort_unless($data['category'] === 'quiz' && (int) $data['max_score'] === count($locked->sourceQuiz->questions),
                    422, 'Transferred quiz assessments must retain Quizzes category and quiz maximum points.');
            }
            abort_if($locked->grades()->where('score', '>', $data['max_score'])->exists(), 422, 'Maximum cannot be lower than an existing score.');
            $locked->update($data);
        });
    }

    public function publish(QuarterGradebook $book): QuarterPublication
    {
        return DB::transaction(function () use ($book) {
            $locked = $this->lock($book, false);
            if ($existing = $locked->publication()->first()) return $existing;
            $this->validSemester($locked);
            abort_unless($locked->roster && $locked->roster === $this->roster($locked->classroom), 422, 'Roster is empty or changed. Sync the draft roster and enter missing scores.');
            abort_unless(array_keys($locked->weights) && count($locked->weights) === count(Assessment::CATEGORIES)
                && !array_diff(array_keys(Assessment::CATEGORIES), array_keys($locked->weights))
                && array_sum($locked->weights) === 100, 422, 'Invalid grading policy.');
            foreach ($locked->weights as $weight) abort_unless(is_int($weight) && $weight >= 0 && $weight <= 100, 422, 'Invalid category weight.');
            $assessments = $locked->assessments()->orderBy('id')->lockForUpdate()->get();
            abort_if($assessments->isEmpty(), 422, 'Add assessments before publication.');
            foreach ($locked->weights as $category => $weight) {
                abort_if($weight > 0 && !$assessments->where('category', $category)->count(), 422, 'Every positive-weight category needs assessment points.');
            }
            foreach ($assessments as $assessment) {
                $grades = $assessment->grades()->orderBy('student_id')->get();
                abort_unless($grades->pluck('student_id')->all() === $locked->roster, 422, 'Assessment roster differs from quarter roster.');
                foreach ($grades as $grade) abort_if($grade->score === null || $grade->score < 0 || $grade->score > $assessment->max_score, 422, 'All roster scores are required, within range. Zero is a valid score.');
            }
            $results = app(QuarterCalculation::class)->calculate($locked);
            $classroom = $locked->classroom;
            $semester = $classroom->academicSemester;
            $publication = QuarterPublication::create([
                'quarter_gradebook_id' => $locked->id, 'published_by' => auth()->id(), 'published_at' => now(),
                'snapshot' => ['class_id' => $classroom->id, 'class_name' => $classroom->name,
                    'semester_id' => $semester->id, 'semester_name' => $semester->name, 'school_year' => $semester->schoolYear?->name,
                    'quarter_id' => $locked->quarter_id, 'quarter_name' => $locked->quarter->name,
                    'weights' => $locked->weights, 'policy' => QuarterCalculation::POLICY, 'results' => $results],
            ]);
            foreach ($assessments as $assessment) $assessment->update(['status' => 'published', 'published_at' => now(), 'published_by' => auth()->id()]);
            return $publication;
        });
    }

    public function semester(Classroom $classroom): SemesterPublication
    {
        return DB::transaction(function () use ($classroom) {
            $classroom = Classroom::whereKey($classroom->id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher(auth()->user(), $classroom);
            abort_unless($classroom->semester_id, 422, 'Resolve the class semester first.');
            if ($existing = SemesterPublication::where('class_id', $classroom->id)->where('semester_id', $classroom->semester_id)->first()) return $existing;
            // Freeze quarter configuration during the completeness check.
            $quarterIds = Quarter::where('semester_id', $classroom->semester_id)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            abort_unless($quarterIds, 422, 'Semester has no quarters.');
            $books = QuarterGradebook::where('class_id', $classroom->id)->whereIn('quarter_id', $quarterIds)->with('publication')->orderBy('quarter_id')->lockForUpdate()->get();
            abort_unless($books->count() === count($quarterIds) && $books->every(fn ($book) => $book->publication !== null), 422, 'Publish every quarter in the semester before its report card.');
            $roster = null;
            $results = [];
            foreach ($books as $book) {
                // Corrections are append-only overlays; future semester cards must
                // average the corrected quarter results, never the superseded ones.
                $snapshot = PublishedResults::quarterSnapshot($book->publication);
                $ids = array_map('intval', array_keys($snapshot['results'])); sort($ids);
                if ($roster !== null) abort_unless($roster === $ids, 422, 'Quarter rosters must match for semester averaging.');
                $roster = $ids;
                foreach ($snapshot['results'] as $id => $result) {
                    if (!isset($results[$id])) $results[$id] = ['student_id' => (int) $id, 'name' => $result['name'], 'quarters' => [], 'sum' => '0'];
                    $results[$id]['quarters'][] = ['publication_id' => $book->publication->id, 'quarter_name' => $snapshot['quarter_name'],
                        'grade' => $result['grade'], 'unrounded' => $result['unrounded'], 'categories' => $result['categories'],
                        'correction' => $result['correction'] ?? null];
                    $results[$id]['sum'] = bcadd($results[$id]['sum'], $result['unrounded'], 16);
                }
            }
            foreach ($results as &$result) {
                $result['unrounded'] = bcdiv($result['sum'], (string) count($books), 16);
                $result['grade'] = QuarterCalculation::rounded($result['unrounded']);
                unset($result['sum']);
            }
            unset($result);
            return SemesterPublication::create(['class_id' => $classroom->id, 'semester_id' => $classroom->semester_id,
                'published_by' => auth()->id(), 'published_at' => now(),
                'snapshot' => ['class_name' => $classroom->name, 'semester_name' => $classroom->academicSemester->name,
                    'school_year' => $classroom->academicSemester->schoolYear?->name,
                    'policy' => QuarterCalculation::POLICY, 'results' => $results],
            ]);
        });
    }
}
