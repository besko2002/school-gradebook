<?php

namespace App\Actions;

use App\Models\{Assessment, Classroom, QuarterGradebook};
use App\Support\ClassAccess;

class LockAssessment
{
    // Must run in a transaction. All quarter writers use class -> book -> assessment.
    public static function handle(Assessment $assessment, bool $edit = false): Assessment
    {
        if ($assessment->quarter_gradebook_id) {
            $classroom = Classroom::whereKey($assessment->class_id)->lockForUpdate()->firstOrFail();
            ClassAccess::teacher(auth()->user(), $classroom);
            $book = QuarterGradebook::whereKey($assessment->quarter_gradebook_id)->lockForUpdate()->firstOrFail();
            if ($edit) {
                abort_if($book->publication()->exists(), 422, 'Published quarter scores cannot change.');
                app(QuarterGradebooks::class)->validSemester($book);
            }
        }
        return Assessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
    }

    public static function individualPublication(Assessment $assessment): void
    {
        abort_if($assessment->quarter_gradebook_id && !$assessment->quarterGradebook->publication()->exists(),
            422, 'Publish this assessment through its quarter gradebook.');
    }
}
