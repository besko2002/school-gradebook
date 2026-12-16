<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Classroom;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\GradingScale;
use App\Models\Quarter;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Semester;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's default data.
     */
    public function run(): void
    {
        // Seed default 4.0 grading scale bands.
        foreach (GradingScale::DEFAULT_BANDS as $band) {
            GradingScale::firstOrCreate(
                ['name' => 'Standard 4.0', 'letter' => $band['letter']],
                [
                    'min_percentage' => $band['min_percentage'],
                    'max_percentage' => $band['max_percentage'],
                    'gpa_points' => $band['gpa_points'],
                    'is_default' => true,
                    'sort_order' => $band['sort_order'],
                ],
            );
        }

        // School administrator for the Phase 1 admin workflows.
        User::firstOrCreate(['email' => 'admin@test.com'], [
            'name' => 'School Admin',
            'password_hash' => Hash::make('password'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Academic calendar and placement.
        $schoolYear = SchoolYear::firstOrCreate(['name' => '2026–2027'], [
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_active' => true,
        ]);

        $semester = Semester::firstOrCreate(
            ['school_year_id' => $schoolYear->id, 'name' => 'Fall 2026'],
            ['start_date' => '2026-09-01', 'end_date' => '2026-12-20', 'is_active' => true],
        );

        $quarter = Quarter::firstOrCreate(
            ['semester_id' => $semester->id, 'name' => 'Q1'],
            ['start_date' => '2026-09-01', 'end_date' => '2026-10-31', 'is_active' => true],
        );

        $section = Section::firstOrCreate(['name' => 'Grade 10 – A'], [
            'program_level' => 'Grade 10',
            'school_year_id' => $schoolYear->id,
            'semester_id' => $semester->id,
            'quarter_id' => $quarter->id,
            'is_active' => true,
        ]);

        $teacher = User::firstOrCreate(['email' => 'teacher@test.com'], [
            'name' => 'Math Teacher',
            'password_hash' => Hash::make('password'),
            'role' => 'teacher',
            'is_active' => true,
        ]);

        $student1 = User::firstOrCreate(['email' => 'student1@test.com'], [
            'name' => 'Student One',
            'password_hash' => Hash::make('password'),
            'role' => 'student',
            'student_number' => 'S-1001',
            'is_active' => true,
        ]);

        $student2 = User::firstOrCreate(['email' => 'student2@test.com'], [
            'name' => 'Student Two',
            'password_hash' => Hash::make('password'),
            'role' => 'student',
            'student_number' => 'S-1002',
            'is_active' => true,
        ]);

        $student3 = User::firstOrCreate(['email' => 'student3@test.com'], [
            'name' => 'Student Three',
            'password_hash' => Hash::make('password'),
            'role' => 'student',
            'student_number' => 'S-1003',
            'is_active' => true,
        ]);

        // Create classrooms
        $classroom1 = Classroom::firstOrCreate(['code' => 'MATH101'], [
            'name' => 'Math 101',
            'semester' => $semester->name,
            'semester_id' => $semester->id,
            'section_id' => $section->id,
            'teacher_id' => $teacher->id,
        ]);

        $classroom2 = Classroom::firstOrCreate(['code' => 'SCIENCE101'], [
            'name' => 'Science 101',
            'semester' => $semester->name,
            'semester_id' => $semester->id,
            'section_id' => $section->id,
            'teacher_id' => $teacher->id,
        ]);

        // Sample roster rows are fixture data; normal enrollment uses teacher invites.
        foreach ([[$classroom1, $student1], [$classroom1, $student2], [$classroom2, $student2], [$classroom2, $student3]] as [$classroom, $student]) {
            $classroom->enrollments()->firstOrCreate(['student_id' => $student->id], ['status' => 'active']);
        }

        // Create assessments
        $assessment1 = Assessment::firstOrCreate(['class_id' => $classroom1->id, 'title' => 'Midterm Exam'], [
            'title' => 'Midterm Exam',
            'max_score' => 100,
            'status' => 'draft',
            'class_id' => $classroom1->id,
            'teacher_id' => $teacher->id,
        ]);

        $assessment2 = Assessment::firstOrCreate(['class_id' => $classroom1->id, 'title' => 'Final Exam'], [
            'title' => 'Final Exam',
            'max_score' => 100,
            'status' => 'draft',
            'class_id' => $classroom1->id,
            'teacher_id' => $teacher->id,
        ]);

        // Create grades (snapshot of roster at creation time)
        $classroom1->enrollments()->where('status', 'active')->each(function ($enrollment) use ($assessment1) {
            Grade::firstOrCreate([
                'assessment_id' => $assessment1->id,
                'student_id' => $enrollment->student_id,
            ], ['score' => null]);
        });
    }
}
