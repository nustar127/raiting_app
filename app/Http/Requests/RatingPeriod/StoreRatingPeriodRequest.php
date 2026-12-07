<?php

namespace App\Http\Requests\RatingPeriod;

use Illuminate\Foundation\Http\FormRequest;

class StoreRatingPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && ($user->isAdmin() || $user->isDean());
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        if ($user?->isDean() && $user->deanEmployee) {
            $this->merge(['faculty_id' => $user->deanEmployee->faculty_id]);
        }
    }

    public function rules(): array
    {
        return [
            'faculty_id' => ['required', 'integer', 'exists:faculties,id'],
            'name' => ['required', 'string', 'max:150'],
            'academic_year' => ['required', 'integer', 'min:2020', 'max:2050'],
            'semester' => ['required', 'integer', 'in:1,2'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'courses' => ['required', 'array', 'min:1'],
            'courses.*' => ['integer', 'between:1,6'],
            'force' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'faculty_id.required' => 'Факультет обязателен.',
            'faculty_id.exists' => 'Указанный факультет не существует.',
            'name.required' => 'Наименование периода обязательно.',
            'academic_year.required' => 'Учебный год обязателен.',
            'semester.in' => 'Семестр должен быть 1 или 2.',
            'start_date.required' => 'Дата начала обязательна.',
            'end_date.required' => 'Дата окончания обязательна.',
            'end_date.after' => 'Дата окончания должна быть позже даты начала.',
            'courses.required' => 'Выберите хотя бы один курс.',
            'courses.min' => 'Выберите хотя бы один курс.',
            'courses.*.integer' => 'Курс должен быть числом.',
            'courses.*.between' => 'Курс должен быть от 1 до 6.',
        ];
    }
}
