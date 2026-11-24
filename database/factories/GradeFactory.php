<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\Grade;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class GradeFactory extends Factory
{
    protected $model = Grade::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'student_id' => User::factory()->student(),
            'score' => null,
            'graded_at' => null,
            'graded_by' => null,
        ];
    }
}
