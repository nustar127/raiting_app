<?php

namespace App\Services\Rating;

use App\Models\Curriculum;
use App\Models\Module;
use App\Models\RatingPeriod;
use App\Models\WeightCoefficient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeightService
{
    /**
     * Утвердить все веса периода. Проверяет суммы на всех уровнях.
     *
     * @throws ValidationException
     */
    public function approveAll(RatingPeriod $period, int $approverId): void
    {
        $problems = $this->validateWeights($period);

        if (!empty($problems)) {
            throw ValidationException::withMessages([
                'weights' => $problems,
            ]);
        }

        DB::transaction(function () use ($period, $approverId) {
            WeightCoefficient::where('period_id', $period->id)
                ->whereNull('approved_by')
                ->update([
                    'approved_by' => $approverId,
                    'approved_at' => now(),
                ]);
        });
    }

    /**
     * @return array<string> Список проблем
     */
    private function validateWeights(RatingPeriod $period): array
    {
        $problems = [];

        $curricula = Curriculum::query()
            ->whereHas('group', fn($q) => $q->where('faculty_id', $period->faculty_id))
            ->with(['modules', 'discipline'])
            ->get();

        foreach ($curricula as $curriculum) {
            $disciplineName = $curriculum->discipline?->name ?? "Curriculum #{$curriculum->id}";

            $weights = WeightCoefficient::where('period_id', $period->id)
                ->where('curriculum_id', $curriculum->id)
                ->get();

            if ($weights->isEmpty()) {
                continue; // нет весов — нечего утверждать, пропускаем
            }

            $disciplineWeights = $weights->where('level', WeightCoefficient::LEVEL_DISCIPLINE);
            $moduleWeights = $weights->where('level', WeightCoefficient::LEVEL_MODULE);
            $workWeights = $weights->where('level', WeightCoefficient::LEVEL_WORK);

            // 1. discipline-level
            if ($disciplineWeights->isNotEmpty()) {
                $sum = (float) $disciplineWeights->sum('weight_value');
                if (abs($sum - 1.0) > 0.0001) {
                    $problems[] = sprintf(
                        '%s: сумма весов уровня «дисциплина» = %.2f, требуется 1.00.',
                        $disciplineName,
                        $sum
                    );
                }
            }

            // 2. module-level
            if ($moduleWeights->isNotEmpty()) {
                $sum = (float) $moduleWeights->sum('weight_value');
                if (abs($sum - 1.0) > 0.0001) {
                    $problems[] = sprintf(
                        '%s: сумма весов модулей = %.2f, требуется 1.00.',
                        $disciplineName,
                        $sum
                    );
                }

                $weightedModuleIds = $moduleWeights->pluck('module_id')->unique()->all();
                $allModuleIds = $curriculum->modules->pluck('id')->all();
                $missing = array_diff($allModuleIds, $weightedModuleIds);
                if (!empty($missing)) {
                    $missingNumbers = $curriculum->modules
                        ->whereIn('id', $missing)
                        ->pluck('order_number')
                        ->all();
                    $problems[] = sprintf(
                        '%s: не заданы веса для модулей: %s.',
                        $disciplineName,
                        implode(', ', $missingNumbers)
                    );
                }
            }

            // 3. work-level
            if ($workWeights->isNotEmpty()) {
                foreach ($workWeights->groupBy('module_id') as $moduleId => $ws) {
                    $sum = (float) $ws->sum('weight_value');
                    if (abs($sum - 1.0) > 0.0001) {
                        $module = $curriculum->modules->firstWhere('id', $moduleId);
                        $moduleNumber = $module?->order_number ?? $moduleId;
                        $problems[] = sprintf(
                            '%s, модуль %d: сумма весов работ = %.2f, требуется 1.00.',
                            $disciplineName,
                            $moduleNumber,
                            $sum
                        );
                    }
                }
            }
        }

        return $problems;
    }

    /**
     * Сводка по всем планам периода: статус утверждения и суммы весов.
     *
     * @return array<array{
     *     curriculum_id: int,
     *     discipline_name: string,
     *     discipline_code: string,
     *     group_name: string,
     *     course_number: int,
     *     semester_number: int,
     *     modules_count: int,
     *     weights_count: int,
     *     approved: bool,
     *     module_sum: float,
     *     works_ok: bool,
     *     problems: array<string>
     * }>
     */
    public function getSummary(RatingPeriod $period): array
    {
        $curricula = Curriculum::query()
            ->whereHas('group', fn($q) => $q->where('faculty_id', $period->faculty_id))
            ->with(['modules', 'discipline', 'group'])
            ->get();

        $result = [];

        foreach ($curricula as $curriculum) {
            $weights = WeightCoefficient::where('period_id', $period->id)
                ->where('curriculum_id', $curriculum->id)
                ->get();

            $moduleWeights = $weights->where('level', WeightCoefficient::LEVEL_MODULE);
            $workWeights = $weights->where('level', WeightCoefficient::LEVEL_WORK);

            $moduleSum = $moduleWeights->isNotEmpty()
                ? round((float) $moduleWeights->sum('weight_value'), 4)
                : 0.0;

            $approved = $weights->isNotEmpty() && $weights->every(fn($w) => $w->isApproved());

            // Проверка сумм весов работ по каждому модулю
            $worksOk = true;
            foreach ($workWeights->groupBy('module_id') as $ws) {
                $sum = (float) $ws->sum('weight_value');
                if (abs($sum - 1.0) > 0.0001) {
                    $worksOk = false;
                    break;
                }
            }

            // Проблемы по этому плану
            $problems = $this->validateOneCurriculum($period, $curriculum);

            $result[] = [
                'curriculum_id' => $curriculum->id,
                'discipline_name' => $curriculum->discipline?->name ?? '—',
                'discipline_code' => $curriculum->discipline?->code ?? '—',
                'group_name' => $curriculum->group?->name ?? '—',
                'course_number' => (int) $curriculum->course_number,
                'semester_number' => (int) $curriculum->semester_number,
                'modules_count' => $curriculum->modules->count(),
                'weights_count' => $weights->count(),
                'approved' => $approved,
                'module_sum' => $moduleSum,
                'works_ok' => $worksOk,
                'problems' => $problems,
            ];
        }

        return $result;
    }

    /**
     * Проверка весов одного плана (для summary).
     */
    private function validateOneCurriculum(RatingPeriod $period, Curriculum $curriculum): array
    {
        $problems = [];
        $disciplineName = $curriculum->discipline?->name ?? "План #{$curriculum->id}";

        $weights = WeightCoefficient::where('period_id', $period->id)
            ->where('curriculum_id', $curriculum->id)
            ->get();

        if ($weights->isEmpty()) {
            return ['Веса не заданы.'];
        }

        $moduleWeights = $weights->where('level', WeightCoefficient::LEVEL_MODULE);
        $workWeights = $weights->where('level', WeightCoefficient::LEVEL_WORK);

        if ($moduleWeights->isNotEmpty()) {
            $sum = (float) $moduleWeights->sum('weight_value');
            if (abs($sum - 1.0) > 0.0001) {
                $problems[] = sprintf('Сумма весов модулей = %.2f, требуется 1.00.', $sum);
            }

            $weightedIds = $moduleWeights->pluck('module_id')->unique()->all();
            $allIds = $curriculum->modules->pluck('id')->all();
            $missing = array_diff($allIds, $weightedIds);
            if (!empty($missing)) {
                $missingNumbers = $curriculum->modules
                    ->whereIn('id', $missing)
                    ->pluck('order_number')
                    ->all();
                $problems[] = sprintf('Не заданы веса модулей: %s.', implode(', ', $missingNumbers));
            }
        }

        foreach ($workWeights->groupBy('module_id') as $moduleId => $ws) {
            $sum = (float) $ws->sum('weight_value');
            if (abs($sum - 1.0) > 0.0001) {
                $module = $curriculum->modules->firstWhere('id', $moduleId);
                $problems[] = sprintf(
                    'Модуль %d: сумма весов работ = %.2f, требуется 1.00.',
                    $module?->order_number ?? $moduleId,
                    $sum
                );
            }
        }

        return $problems;
    }
}
