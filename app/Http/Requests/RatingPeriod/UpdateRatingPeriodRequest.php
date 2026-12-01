<?php

namespace App\Http\Requests\RatingPeriod;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRatingPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user || (!$user->isAdmin() && !$user->isDean())) {
            return false;
        }

        $period = $this->route('period');
        if (!$period) {
            return false;
        }

        // Декан — только свой факультет
        if ($user->isDean() && $user->deanEmployee?->faculty_id !== $period->faculty_id) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'academic_year' => ['sometimes', 'required', 'integer', 'min:2020', 'max:2050'],
            'semester' => ['sometimes', 'required', 'integer', 'in:1,2'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'required', 'date', 'after:start_date'],
            'courses' => ['sometimes', 'required', 'array', 'min:1'],
            'courses.*' => ['integer', 'between:1,6'],
        ];
    }

    public function messages(): array
    {
        return [
            'courses.min' => 'Выберите хотя бы один курс.',
            'courses.*.between' => 'Курс должен быть от 1 до 6.',
        ];
    }
}
