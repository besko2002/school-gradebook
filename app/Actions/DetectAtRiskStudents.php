<?php

namespace App\Actions;

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\QuarterGradebook;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Support\AttendanceSummary;
use App\Support\PublishedResults;

class DetectAtRiskStudents
{
    /**
     * Evaluate every actively enrolled student in a classroom and return explainable risk assessments.
     *
     * @return array{
     *   summary: array{total: int, high: int, medium: int, low: int, flagged: int},
     *   students: array<int, array<string, mixed>>
     * }
     */
    public function forClassroom(Classroom $classroom): array
    {
        $enrollments = $classroom->enrollments()
            ->where('status', 'active')
            ->with('student')
            ->orderBy('student_id')
            ->get();

        $students = $enrollments
            ->pluck('student')
            ->filter(fn (?User $user) => $user !== null && $user->role === 'student')
            ->values();

        if ($students->isEmpty()) {
            return [
                'summary' => ['total' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'flagged' => 0],
                'students' => [],
            ];
        }

        $studentIds = $students->pluck('id')->all();

        // 1. Quarter gradebooks (published snapshots + draft calculations), ordered chronologically by quarter_id.
        $books = QuarterGradebook::where('class_id', $classroom->id)
            ->with(['quarter', 'publication', 'assessments.grades'])
            ->orderBy('quarter_id')
            ->get();

        $quarterGradesByStudent = [];
        foreach ($books as $book) {
            if ($book->publication) {
                $snapshot = PublishedResults::quarterSnapshot($book->publication);
                foreach ($studentIds as $sid) {
                    $entry = $snapshot['results'][(string) $sid] ?? null;
                    if ($entry && isset($entry['grade'])) {
                        $quarterGradesByStudent[$sid][] = [
                            'quarter' => $book->quarter?->name ?? 'Quarter',
                            'grade' => (string) $entry['grade'],
                            'published' => true,
                        ];
                    }
                }
            } else {
                // Compute draft percentage from graded assessments in this quarter.
                foreach ($studentIds as $sid) {
                    $earned = 0;
                    $possible = 0;
                    foreach ($book->assessments as $assessment) {
                        $grade = $assessment->grades->firstWhere('student_id', $sid);
                        if ($grade && $grade->score !== null) {
                            $earned += (int) $grade->score;
                            $possible += (int) $assessment->max_score;
                        }
                    }
                    if ($possible > 0) {
                        $pct = AcademicStanding::roundHalfUp(bcdiv((string) ($earned * 100), (string) $possible, 16), 2);
                        $quarterGradesByStudent[$sid][] = [
                            'quarter' => $book->quarter?->name ?? 'Quarter',
                            'grade' => $pct,
                            'published' => false,
                        ];
                    }
                }
            }
        }

        // 2. Class assessments (both quarter and historical) for missing score detection & legacy fallback grade.
        $assessments = Assessment::where('class_id', $classroom->id)
            ->with('grades')
            ->get();

        $missingByStudent = array_fill_keys($studentIds, 0);
        $legacyEarned = array_fill_keys($studentIds, 0);
        $legacyPossible = array_fill_keys($studentIds, 0);

        foreach ($assessments as $assessment) {
            foreach ($assessment->grades as $grade) {
                $sid = (int) $grade->student_id;
                if (!isset($missingByStudent[$sid])) {
                    continue;
                }
                if ($grade->score === null) {
                    $missingByStudent[$sid]++;
                } elseif ($assessment->quarter_gradebook_id === null) {
                    $legacyEarned[$sid] += (int) $grade->score;
                    $legacyPossible[$sid] += (int) $assessment->max_score;
                }
            }
        }

        // 3. Published quizzes with no submitted attempt by student.
        $publishedQuizIds = Quiz::where('class_id', $classroom->id)
            ->whereNotNull('published_at')
            ->pluck('id');

        $submittedByStudent = [];
        if ($publishedQuizIds->isNotEmpty()) {
            $submittedRows = QuizAttempt::whereIn('quiz_id', $publishedQuizIds)
                ->whereIn('student_id', $studentIds)
                ->whereNotNull('submitted_at')
                ->get(['quiz_id', 'student_id']);

            foreach ($submittedRows as $row) {
                $submittedByStudent[(int) $row->student_id][(int) $row->quiz_id] = true;
            }
        }
        $totalPublishedQuizzes = $publishedQuizIds->count();

        // 4. Attendance summaries per student for this classroom.
        $attendanceByStudent = AttendanceSummary::forClassroomStudents($classroom->id, $studentIds);

        $evaluated = [];
        foreach ($students as $student) {
            $sid = (int) $student->id;
            $score = 0;
            $reasons = [];

            // Determine current grade & quarter trend.
            $history = $quarterGradesByStudent[$sid] ?? [];
            $currentGrade = null;
            if ($history !== []) {
                $currentGrade = $history[count($history) - 1]['grade'];
            } elseif ($legacyPossible[$sid] > 0) {
                $currentGrade = AcademicStanding::roundHalfUp(
                    bcdiv((string) ($legacyEarned[$sid] * 100), (string) $legacyPossible[$sid], 16),
                    2
                );
            }

            if ($currentGrade !== null) {
                if (bccomp($currentGrade, '60.00', 2) < 0) {
                    $score += 40;
                    $reasons[] = "Failing current grade ({$currentGrade}%)";
                } elseif (bccomp($currentGrade, '70.00', 2) < 0) {
                    $score += 25;
                    $reasons[] = "Below 70% grade threshold ({$currentGrade}%)";
                } elseif (bccomp($currentGrade, '75.00', 2) < 0) {
                    $score += 12;
                    $reasons[] = "Borderline grade average ({$currentGrade}%)";
                }
            }

            // Quarter-over-quarter declining trend.
            $quarterTrendDelta = null;
            if (count($history) >= 2) {
                $prev = $history[count($history) - 2]['grade'];
                $latest = $history[count($history) - 1]['grade'];
                $delta = bcsub($latest, $prev, 2);
                $quarterTrendDelta = $delta;

                if (bccomp($delta, '-10.00', 2) <= 0) {
                    $score += 20;
                    $reasons[] = "Declining quarter trend ({$prev}% to {$latest}%, {$delta} pts)";
                } elseif (bccomp($delta, '-5.00', 2) <= 0) {
                    $score += 10;
                    $reasons[] = "Downward quarter trend ({$prev}% to {$latest}%, {$delta} pts)";
                }
            }

            // Missing assessments.
            $missingCount = $missingByStudent[$sid] ?? 0;
            if ($missingCount >= 3) {
                $score += 20;
                $reasons[] = "{$missingCount} missing assessment scores";
            } elseif ($missingCount >= 1) {
                $score += 10;
                $reasons[] = $missingCount === 1
                    ? '1 missing assessment score'
                    : "{$missingCount} missing assessment scores";
            }

            // Unsubmitted published quizzes.
            $submittedCount = count($submittedByStudent[$sid] ?? []);
            $unsubmittedQuizzes = max(0, $totalPublishedQuizzes - $submittedCount);
            if ($unsubmittedQuizzes >= 2) {
                $score += 15;
                $reasons[] = "{$unsubmittedQuizzes} unsubmitted quizzes";
            } elseif ($unsubmittedQuizzes === 1) {
                $score += 8;
                $reasons[] = '1 unsubmitted quiz';
            }

            // Attendance rate & unexcused absences.
            $attendance = $attendanceByStudent[$sid];
            $attendanceRate = $attendance['attendance_rate'];
            $unexcusedAbsences = $attendance['absent'];

            if ($attendance['total'] > 0 && $attendanceRate !== null) {
                if (bccomp($attendanceRate, '75.00', 2) < 0) {
                    $score += 30;
                    $reasons[] = "Low attendance rate ({$attendanceRate}%)";
                } elseif (bccomp($attendanceRate, '85.00', 2) < 0) {
                    $score += 15;
                    $reasons[] = "Attendance below 85% ({$attendanceRate}%)";
                }
            }

            if ($unexcusedAbsences >= 3) {
                $score += 20;
                $reasons[] = "{$unexcusedAbsences} unexcused absences";
            } elseif ($unexcusedAbsences >= 2) {
                $score += 10;
                $reasons[] = "{$unexcusedAbsences} unexcused absences";
            }

            $riskScore = min(100, max(0, $score));
            $riskLevel = match (true) {
                $riskScore >= 50 => 'high',
                $riskScore >= 25 => 'medium',
                default => 'low',
            };

            $evaluated[] = [
                'student_id' => $sid,
                'student_name' => $student->name,
                'student_number' => $student->student_number,
                'class_id' => $classroom->id,
                'class_name' => $classroom->name,
                'class_code' => $classroom->code,
                'risk_level' => $riskLevel,
                'risk_score' => $riskScore,
                'current_grade' => $currentGrade,
                'quarter_trend_delta' => $quarterTrendDelta,
                'attendance_rate' => $attendanceRate,
                'unexcused_absences' => $unexcusedAbsences,
                'missing_assessments' => $missingCount,
                'unsubmitted_quizzes' => $unsubmittedQuizzes,
                'reasons' => $reasons,
            ];
        }

        usort($evaluated, fn (array $a, array $b) => [$b['risk_score'], $a['student_name']] <=> [$a['risk_score'], $b['student_name']]);

        return [
            'summary' => $this->summarize($evaluated),
            'students' => $evaluated,
        ];
    }

    /**
     * Aggregate at-risk alerts across all classes assigned to a teacher.
     *
     * @return array{
     *   summary: array{total: int, high: int, medium: int, low: int, flagged: int},
     *   alerts: array<int, array<string, mixed>>
     * }
     */
    public function forTeacher(User $teacher): array
    {
        $classrooms = Classroom::where('teacher_id', $teacher->id)->orderBy('name')->get();

        return $this->aggregateClassrooms($classrooms);
    }

    /**
     * Aggregate at-risk alerts across the entire school for administrators.
     *
     * @return array{
     *   summary: array{total: int, high: int, medium: int, low: int, flagged: int},
     *   alerts: array<int, array<string, mixed>>
     * }
     */
    public function forSchool(): array
    {
        $classrooms = Classroom::orderBy('name')->get();

        return $this->aggregateClassrooms($classrooms);
    }

    /**
     * @param  iterable<Classroom>  $classrooms
     * @return array{
     *   summary: array{total: int, high: int, medium: int, low: int, flagged: int},
     *   alerts: array<int, array<string, mixed>>
     * }
     */
    private function aggregateClassrooms(iterable $classrooms): array
    {
        $all = [];
        foreach ($classrooms as $classroom) {
            $result = $this->forClassroom($classroom);
            foreach ($result['students'] as $row) {
                $all[] = $row;
            }
        }

        usort($all, fn (array $a, array $b) => [$b['risk_score'], $a['student_name']] <=> [$a['risk_score'], $b['student_name']]);

        $flagged = array_values(array_filter($all, fn (array $row) => $row['risk_level'] !== 'low'));

        return [
            'summary' => $this->summarize($all),
            'alerts' => $flagged,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{total: int, high: int, medium: int, low: int, flagged: int}
     */
    private function summarize(array $rows): array
    {
        $high = 0;
        $medium = 0;
        $low = 0;
        foreach ($rows as $row) {
            match ($row['risk_level']) {
                'high' => $high++,
                'medium' => $medium++,
                default => $low++,
            };
        }

        return [
            'total' => count($rows),
            'high' => $high,
            'medium' => $medium,
            'low' => $low,
            'flagged' => $high + $medium,
        ];
    }
}
