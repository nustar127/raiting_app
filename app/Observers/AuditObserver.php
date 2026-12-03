<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\RatingPeriod;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

class AuditObserver
{
    public function __construct(private readonly AuditLogger $logger) {}

    public function created(Model $model): void
    {
        $this->logger->log(
            action: $this->prefix($model) . '.created',
            entity: $model,
            description: 'Создана запись: ' . class_basename($model) . " #{$model->getKey()}",
        );
    }

    public function updated(Model $model): void
    {
        // RatingPeriod::open/close — логируем явно в контроллере
        if ($model instanceof RatingPeriod) {
            $changed = array_keys($model->getChanges());
            $nonUpdated = array_values(array_diff($changed, ['updated_at']));
            if ($nonUpdated === ['status']) {
                return;
            }
        }

        $changes = $model->getChanges();
        unset($changes['updated_at']);

        $this->logger->log(
            action: $this->prefix($model) . '.updated',
            entity: $model,
            description: 'Изменена запись: ' . class_basename($model) . " #{$model->getKey()}",
            oldValue: array_intersect_key($model->getOriginal(), $changes),
            newValue: $changes,
        );
    }

    public function deleted(Model $model): void
    {
        $this->logger->log(
            action: $this->prefix($model) . '.deleted',
            entity: $model,
            description: 'Удалена запись: ' . class_basename($model) . " #{$model->getKey()}",
        );
    }

    private function prefix(Model $model): string
    {
        return match (class_basename($model)) {
            'Student' => 'student',
            'Teacher' => 'teacher',
            'DeanEmployee' => 'dean_employee',
            'Faculty' => 'faculty',
            'Department' => 'department',
            'Group' => 'group',
            'Discipline' => 'discipline',
            'WorkType' => 'work_type',
            'Curriculum' => 'curriculum',
            'Module' => 'module',
            'TeacherAssignment' => 'teacher_assignment',
            'Grade' => 'grade',
            'RatingPeriod' => 'period',
            'WeightCoefficient' => 'weight',
            default => 'entity',
        };
    }
}
