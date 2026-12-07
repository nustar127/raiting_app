<?php

namespace App\Http\Requests\WeightCoefficient;

use App\Models\Module;
use App\Models\RatingPeriod;
use App\Models\WeightCoefficient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWeightCoefficientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'period_id' => ['required', 'integer', 'exists:rating_periods,id'],
            'curriculum_id' => ['required', 'integer', 'exists:curricula,id'],
            'level' => ['required', 'string', Rule::in([
                WeightCoefficient::LEVEL_DISCIPLINE,
                WeightCoefficient::LEVEL_MODULE,
                WeightCoefficient::LEVEL_WORK,
            ])],
            'module_id' => ['nullable', 'integer', 'exists:modules,id'],
            'work_type_id' => ['nullable', 'integer', 'exists:work_types,id'],
            'weight_value' => ['required', 'numeric', 'gt:0', 'max:1'],
            'deadline_date' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'period_id.required' => 'Период обязателен.',
            'period_id.exists' => 'Указанный период не существует.',
            'curriculum_id.required' => 'Учебный план обязателен.',
            'curriculum_id.exists' => 'Указанный учебный план не существует.',
            'level.required' => 'Уровень веса обязателен.',
            'level.in' => 'Уровень должен быть discipline, module или work.',
            'weight_value.required' => 'Значение веса обязательно.',
            'weight_value.gt' => 'Вес должен быть больше 0 и не больше 1.',
            'weight_value.max' => 'Вес должен быть больше 0 и не больше 1.',
            'deadline_date.date' => 'Срок сдачи должен быть корректной датой.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $level = $this->input('level');
            $moduleId = $this->input('module_id');
            $workTypeId = $this->input('work_type_id');
            $periodId = $this->input('period_id');
            $curriculumId = $this->input('curriculum_id');
            $deadline = $this->input('deadline_date');

            // Консистентность level ↔ module_id/work_type_id
            if ($level === WeightCoefficient::LEVEL_DISCIPLINE) {
                if ($moduleId !== null || $workTypeId !== null) {
                    $v->errors()->add('level', 'Для уровня «дисциплина» module_id и work_type_id должны быть пустыми.');
                }
            }

            if ($level === WeightCoefficient::LEVEL_MODULE) {
                if ($moduleId === null) {
                    $v->errors()->add('module_id', 'Для уровня «модуль» обязателен module_id.');
                }
                if ($workTypeId !== null) {
                    $v->errors()->add('work_type_id', 'Для уровня «модуль» work_type_id должен быть пустым.');
                }
            }

            if ($level === WeightCoefficient::LEVEL_WORK) {
                if ($moduleId === null) {
                    $v->errors()->add('module_id', 'Для уровня «работа» обязателен module_id.');
                }
                if ($workTypeId === null) {
                    $v->errors()->add('work_type_id', 'Для уровня «работа» обязателен work_type_id.');
                }
            }

            // Модуль должен принадлежать curriculum
            if ($moduleId !== null && $curriculumId !== null) {
                $module = Module::find($moduleId);
                if ($module && (int) $module->curriculum_id !== (int) $curriculumId) {
                    $v->errors()->add('module_id', 'Модуль не относится к выбранному учебному плану.');
                }
            }

            // Дубли
            if ($level === WeightCoefficient::LEVEL_MODULE && $moduleId !== null) {
                $exists = WeightCoefficient::where('period_id', $periodId)
                    ->where('curriculum_id', $curriculumId)
                    ->where('level', WeightCoefficient::LEVEL_MODULE)
                    ->where('module_id', $moduleId)
                    ->exists();
                if ($exists) {
                    $v->errors()->add('module_id', 'Вес этого модуля уже задан для этого периода.');
                }
            }

            if ($level === WeightCoefficient::LEVEL_WORK && $moduleId !== null && $workTypeId !== null) {
                $exists = WeightCoefficient::where('period_id', $periodId)
                    ->where('curriculum_id', $curriculumId)
                    ->where('level', WeightCoefficient::LEVEL_WORK)
                    ->where('module_id', $moduleId)
                    ->where('work_type_id', $workTypeId)
                    ->exists();
                if ($exists) {
                    $v->errors()->add('work_type_id', 'Вес этого вида работы уже задан для этого модуля.');
                }
            }

            // Период должен быть открыт
            if ($periodId) {
                $period = RatingPeriod::find($periodId);
                if ($period?->isClosed()) {
                    $v->errors()->add('period_id', 'Нельзя менять веса закрытого периода.');
                }
            }

            // deadline_date в пределах периода
            if ($deadline && $periodId) {
                $period = RatingPeriod::find($periodId);
                if ($period) {
                    $deadlineDate = \Carbon\Carbon::parse($deadline)->toDateString();
                    $start = $period->start_date->toDateString();
                    $end = $period->end_date->toDateString();
                    if ($deadlineDate < $start || $deadlineDate > $end) {
                        $v->errors()->add('deadline_date', 'Срок сдачи должен быть в пределах дат периода.');
                    }
                }
            }
        });
    }
}
