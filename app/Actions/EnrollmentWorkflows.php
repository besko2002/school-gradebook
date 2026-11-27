<?php

namespace App\Actions;

use App\Models\{Classroom, Enrollment, QuarterPublication, SemesterPublication, User};
use Illuminate\Support\Facades\DB;

/**
 * Explicit student transfer/withdrawal and term rollover.
 *
 * Both operations keep the original enrollment row, its status history and all
 * published snapshots. They only change current enrollment status and add the
 * new current membership. Preview methods are read-only; confirmation rechecks
 * the same conditions under ordered class locks.
 */
class EnrollmentWorkflows
{
    public function transferPreview(Classroom $source, User $student, ?Classroom $target, string $action): array
    {
        abort_unless($student->role === 'student', 422, 'Choose a student account.');
        abort_unless(in_array($action, ['transfer', 'withdraw'], true), 422, 'Unknown enrollment action.');

        $sourceEnrollment = Enrollment::where('class_id', $source->id)->where('student_id', $student->id)->first();
        $targetEnrollment = $target
            ? Enrollment::where('class_id', $target->id)->where('student_id', $student->id)->first()
            : null;

        $warnings = [];
        $reason = null;
        $already = false;

        if ($action === 'withdraw') {
            if (!$sourceEnrollment) {
                $reason = 'This student has never been enrolled in the source class.';
            } elseif ($sourceEnrollment->status === 'active') {
                // Eligible.
            } elseif ($sourceEnrollment->status === 'dropped') {
                $already = true;
                $warnings[] = 'This student is already withdrawn from the source class.';
            } else {
                $reason = "Cannot withdraw: the source enrollment is {$sourceEnrollment->status}. Resolve it in the roster first.";
            }
        } else {
            if (!$target) {
                $reason = 'Choose a destination class.';
            } elseif ($target->id === $source->id) {
                $reason = 'The destination must be a different class.';
            } elseif (!$sourceEnrollment) {
                $reason = 'This student has never been enrolled in the source class.';
            } elseif ($sourceEnrollment->status === 'dropped' && $targetEnrollment?->status === 'active') {
                $already = true;
                $warnings[] = 'This student is already active in the destination class; the source enrollment is already dropped.';
            } elseif ($sourceEnrollment->status !== 'active') {
                $reason = "Cannot transfer: the source enrollment is {$sourceEnrollment->status}, not active.";
            } elseif ($targetEnrollment && $targetEnrollment->status !== 'active') {
                $reason = "The destination has an inactive enrollment ({$targetEnrollment->status}). Resolve that history manually rather than overwriting it.";
            } elseif ($targetEnrollment?->status === 'active') {
                $warnings[] = 'The student is already active in the destination. Confirming will drop the duplicate source membership.';
            }
        }

        return [
            'ok' => $reason === null,
            'already' => $already,
            'reason' => $reason,
            'action' => $action,
            'student' => $student,
            'source' => $source,
            'target' => $target,
            'source_enrollment' => $sourceEnrollment,
            'target_enrollment' => $targetEnrollment,
            'warnings' => $warnings,
            'preserved' => $this->preservedCounts($source),
        ];
    }

    /**
     * @return array{changed: bool, preview: array}
     */
    public function transfer(Classroom $source, User $student, ?Classroom $target, string $action): array
    {
        return DB::transaction(function () use ($source, $student, $target, $action) {
            $ids = array_values(array_filter([$source->id, $target?->id]));
            sort($ids);
            $lockedClasses = Classroom::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedSource = $lockedClasses->get($source->id);
            $lockedTarget = $target ? $lockedClasses->get($target->id) : null;
            abort_unless($lockedSource, 404);
            if ($target) {
                abort_unless($lockedTarget, 422, 'The destination class no longer exists.');
            }

            $lockedStudent = User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $preview = $this->transferPreview($lockedSource, $lockedStudent, $lockedTarget, $action);
            abort_unless($preview['ok'], 422, $preview['reason'] ?? 'This transfer is not allowed.');
            if ($preview['already']) {
                return ['changed' => false, 'preview' => $preview];
            }

            $sourceEnrollment = Enrollment::where('class_id', $lockedSource->id)
                ->where('student_id', $lockedStudent->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($action === 'withdraw') {
                $sourceEnrollment->update(['status' => 'dropped']);
                return ['changed' => true, 'preview' => $preview];
            }

            $targetEnrollment = Enrollment::where('class_id', $lockedTarget->id)
                ->where('student_id', $lockedStudent->id)
                ->lockForUpdate()
                ->first();
            if ($targetEnrollment && $targetEnrollment->status !== 'active') {
                abort(422, 'The destination enrollment changed while confirming. Preview again.');
            }
            if (!$targetEnrollment) {
                Enrollment::create([
                    'class_id' => $lockedTarget->id,
                    'student_id' => $lockedStudent->id,
                    'status' => 'active',
                ]);
            }
            // Keep the original membership record, but end its current activity.
            $sourceEnrollment->update(['status' => 'dropped']);

            return ['changed' => true, 'preview' => $preview];
        });
    }

    public function rolloverPreview(Classroom $source, Classroom $target): array
    {
        $blocked = null;
        if ($source->id === $target->id) {
            $blocked = 'Choose a different destination class.';
        } elseif (!$source->semester_id || !$target->semester_id) {
            $blocked = 'Both classes need a resolved semester before a term rollover.';
        } elseif ($source->semester_id === $target->semester_id) {
            $blocked = 'Term rollover requires a destination in a different semester. Use student transfer for same-term moves.';
        }

        $rows = [];
        if (!$blocked) {
            $source->loadMissing('enrollments.student');
            foreach ($source->enrollments->where('status', 'active')->sortBy('student_id') as $enrollment) {
                $student = $enrollment->student;
                if (!$student || $student->role !== 'student') {
                    continue;
                }
                $targetEnrollment = Enrollment::where('class_id', $target->id)->where('student_id', $student->id)->first();
                $planned = 'rollover';
                $message = 'Create an active destination enrollment and mark the source completed.';
                if ($targetEnrollment?->status === 'active') {
                    $planned = 'complete_source';
                    $message = 'Already active in the destination; mark the source completed.';
                } elseif ($targetEnrollment) {
                    $planned = 'blocked';
                    $message = "Destination history is {$targetEnrollment->status}; resolve it manually. This row will be skipped.";
                }
                $rows[] = [
                    'student' => $student,
                    'source_enrollment' => $enrollment,
                    'target_enrollment' => $targetEnrollment,
                    'planned' => $planned,
                    'message' => $message,
                ];
            }
        }

        return [
            'ok' => $blocked === null,
            'reason' => $blocked,
            'source' => $source,
            'target' => $target,
            'rows' => $rows,
            'eligible' => collect($rows)->whereIn('planned', ['rollover', 'complete_source'])->count(),
            'blocked_rows' => collect($rows)->where('planned', 'blocked')->count(),
            'preserved' => $this->preservedCounts($source),
        ];
    }

    /**
     * @return array{changed: int, blocked: int, preview: array}
     */
    public function rollover(Classroom $source, Classroom $target): array
    {
        return DB::transaction(function () use ($source, $target) {
            $ids = [$source->id, $target->id];
            sort($ids);
            $lockedClasses = Classroom::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedSource = $lockedClasses->get($source->id);
            $lockedTarget = $lockedClasses->get($target->id);
            abort_unless($lockedSource && $lockedTarget, 422, 'A class changed while preparing the rollover. Preview again.');

            $preview = $this->rolloverPreview($lockedSource, $lockedTarget);
            abort_unless($preview['ok'], 422, $preview['reason'] ?? 'This rollover is not allowed.');

            $changed = 0;
            $blocked = 0;
            foreach ($preview['rows'] as $row) {
                if ($row['planned'] === 'blocked') {
                    $blocked++;
                    continue;
                }
                $sourceEnrollment = Enrollment::whereKey($row['source_enrollment']->id)->lockForUpdate()->first();
                if (!$sourceEnrollment || $sourceEnrollment->status !== 'active') {
                    continue; // Retry after a successful request is a no-op.
                }
                $targetEnrollment = Enrollment::where('class_id', $lockedTarget->id)
                    ->where('student_id', $row['student']->id)
                    ->lockForUpdate()
                    ->first();
                if ($targetEnrollment && $targetEnrollment->status !== 'active') {
                    $blocked++;
                    continue; // Do not overwrite an inactive destination history.
                }
                if (!$targetEnrollment) {
                    Enrollment::create([
                        'class_id' => $lockedTarget->id,
                        'student_id' => $row['student']->id,
                        'status' => 'active',
                    ]);
                }
                $sourceEnrollment->update(['status' => 'completed']);
                $changed++;
            }

            return ['changed' => $changed, 'blocked' => $blocked, 'preview' => $preview];
        });
    }

    private function preservedCounts(Classroom $source): array
    {
        return [
            'quarter_publications' => QuarterPublication::whereHas('gradebook', fn ($query) => $query->where('class_id', $source->id))->count(),
            'semester_publications' => SemesterPublication::where('class_id', $source->id)->count(),
        ];
    }
}
