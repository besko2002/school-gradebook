<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublishAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'teacher';
    }

    public function rules(): array
    {
        return [];
    }

    public function attributes(): array
    {
        return [];
    }
}
