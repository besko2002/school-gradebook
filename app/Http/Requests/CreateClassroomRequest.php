<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateClassroomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'teacher';
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:255',
            'code' => 'required|string|min:3|max:50|unique:classes,code',
            'semester' => 'required|string|min:3|max:50',
            'teacher_id' => 'prohibited',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'class name',
            'code' => 'class code',
            'semester' => 'semester',
            'teacher_id' => 'teacher',
        ];
    }
}
