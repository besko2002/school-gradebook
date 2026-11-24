<?php

namespace App\Http\Requests;

use App\Models\Assessment;
use Illuminate\Foundation\Http\FormRequest;

class SaveScoresRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assessment = $this->route('assessment');

        return $assessment instanceof Assessment
            && ($this->user()?->can('saveGrades', $assessment) ?? false);
    }

    public function rules(): array
    {
        return [
            'grades' => 'required|array|min:1',
            'grades.*.student_id' => 'required|exists:users,id,role,student',
            'grades.*.score' => 'required|integer|min:0',
        ];
    }

    public function attributes(): array
    {
        return [
            'grades' => 'score entries',
            'grades.*.student_id' => 'student',
            'grades.*.score' => 'score',
        ];
    }
}
