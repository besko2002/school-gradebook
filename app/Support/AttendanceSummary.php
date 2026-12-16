<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\Classroom;

class AttendanceSummary
{
    /**
     * Compute attendance totals and BCMath-rounded attendance rate for a single student.
     *
     * Attendance rate excludes excused sessions from the denominator when unexcused/attended
     * sessions exist, so excused absences do not penalize a student while unexcused absences
     * reduce the rate accurately.
     *
     * @return array{
     *   total: int,
     *   present: int,
     *   late: int,
     *   excused: int,
     *   absent: int,
     *   unexcused_absences: int,
     *   attendance_rate: ?string
     * }
     */
    public static function forStudent(int $studentId, ?int $classId = null, ?int $semesterId = null): array
    {
        $query = AttendanceRecord::query()
            ->where('attendance_records.student_id', $studentId)
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id');

        if ($classId !== null) {
            $query->where('attendance_sessions.class_id', $classId);
        }

        if ($semesterId !== null) {
            $classIds = Classroom::where('semester_id', $semesterId)->pluck('id');
            $query->whereIn('attendance_sessions.class_id', $classIds);
        }

        $counts = $query
            ->selectRaw('attendance_records.status, COUNT(*) as aggregate')
            ->groupBy('attendance_records.status')
            ->pluck('aggregate', 'status');

        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $absent = (int) ($counts['absent'] ?? 0);
        $total = $present + $late + $excused + $absent;

        return self::fromCounts($present, $late, $excused, $absent, $total);
    }

    /**
     * Compute summaries keyed by student_id for all students in a classroom.
     *
     * @param  array<int, int>  $studentIds
     * @return array<int, array{total: int, present: int, late: int, excused: int, absent: int, unexcused_absences: int, attendance_rate: ?string}>
     */
    public static function forClassroomStudents(int $classId, array $studentIds): array
    {
        $summaries = [];
        foreach ($studentIds as $studentId) {
            $summaries[(int) $studentId] = self::fromCounts(0, 0, 0, 0, 0);
        }

        if ($studentIds === []) {
            return $summaries;
        }

        $rows = AttendanceRecord::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_sessions.class_id', $classId)
            ->whereIn('attendance_records.student_id', $studentIds)
            ->selectRaw('attendance_records.student_id, attendance_records.status, COUNT(*) as aggregate')
            ->groupBy('attendance_records.student_id', 'attendance_records.status')
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $sid = (int) $row->student_id;
            $buckets[$sid][$row->status] = (int) $row->aggregate;
        }

        foreach ($studentIds as $studentId) {
            $sid = (int) $studentId;
            $present = $buckets[$sid]['present'] ?? 0;
            $late = $buckets[$sid]['late'] ?? 0;
            $excused = $buckets[$sid]['excused'] ?? 0;
            $absent = $buckets[$sid]['absent'] ?? 0;
            $summaries[$sid] = self::fromCounts($present, $late, $excused, $absent, $present + $late + $excused + $absent);
        }

        return $summaries;
    }

    /**
     * @return array{total: int, present: int, late: int, excused: int, absent: int, unexcused_absences: int, attendance_rate: ?string}
     */
    public static function fromCounts(int $present, int $late, int $excused, int $absent, int $total): array
    {
        $rate = null;
        if ($total > 0) {
            $countable = $present + $late + $absent;
            if ($countable === 0) {
                $rate = '100.00';
            } else {
                $raw = bcdiv((string) (($present + $late) * 100), (string) $countable, 16);
                $rate = bcadd($raw, '0.005', 2);
            }
        }

        return [
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'excused' => $excused,
            'absent' => $absent,
            'unexcused_absences' => $absent,
            'attendance_rate' => $rate,
        ];
    }
}
