<?php

namespace Database\Factories;

use App\Models\Classroom;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClassroomFactory extends Factory
{
    protected $model = Classroom::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true) . ' Class',
            'code' => strtoupper(fake()->unique()->lexify('???')) . fake()->unique()->numerify('###'),
            'semester' => 'Fall ' . date('Y'),
            'teacher_id' => null,
        ];
    }
}
