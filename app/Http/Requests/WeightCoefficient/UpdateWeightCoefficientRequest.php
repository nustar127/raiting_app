<?php

namespace App\Http\Requests\WeightCoefficient;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWeightCoefficientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'weight_value' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:1'],
            'deadline_date' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'weight_value.gt' => 'Вес должен быть больше 0 и не больше 1.',
            'weight_value.max' => 'Вес должен быть больше 0 и не больше 1.',
        ];
    }
}
