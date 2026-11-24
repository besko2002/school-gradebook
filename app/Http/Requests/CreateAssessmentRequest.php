<?php

namespace App\Http\Requests;

use App\Models\Assessment;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class CreateAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'teacher';
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|min:3|max:255',
            'max_score' => 'required|integer|min:1',
            'category' => ['sometimes', 'required', Rule::in(array_keys(Assessment::CATEGORIES))],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'assessment title',
            'max_score' => 'maximum score',
        ];
    }
}
