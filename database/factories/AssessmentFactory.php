<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssessmentFactory extends Factory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'max_score' => 100,
            'status' => 'draft',
            'class_id' => Classroom::factory(),
            'teacher_id' => User::factory()->teacher(),
        ];
    }
}
