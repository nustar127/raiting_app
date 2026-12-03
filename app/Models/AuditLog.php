<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null; // только created_at

    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'description',
        'old_value',
        'new_value',
        'ip_address',
    ];

    protected $casts = [
        'old_value' => 'array',
        'new_value' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return self::labelFor($this->action);
    }

    /**
     * Человекочитаемые подписи по коду действия.
     */
    public static function labels(): array
    {
        return [
            'auth.login' => 'Вход в систему',
            'auth.logout' => 'Выход из системы',
            'auth.login_failed' => 'Неудачная попытка входа',
            'auth.password_changed' => 'Смена пароля',

            'user.created' => 'Создание пользователя',
            'user.blocked' => 'Блокировка пользователя',
            'user.unblocked' => 'Разблокировка пользователя',
            'user.password_reset' => 'Сброс пароля пользователю',

            'student.created' => 'Создание студента',
            'student.updated' => 'Изменение студента',
            'student.deleted' => 'Удаление студента',

            'teacher.created' => 'Создание преподавателя',
            'teacher.updated' => 'Изменение преподавателя',
            'teacher.deleted' => 'Удаление преподавателя',

            'dean_employee.created' => 'Создание сотрудника деканата',
            'dean_employee.updated' => 'Изменение сотрудника деканата',
            'dean_employee.deleted' => 'Удаление сотрудника деканата',

            'faculty.created' => 'Создание факультета',
            'faculty.updated' => 'Изменение факультета',
            'faculty.deleted' => 'Удаление факультета',

            'department.created' => 'Создание кафедры',
            'department.updated' => 'Изменение кафедры',
            'department.deleted' => 'Удаление кафедры',

            'group.created' => 'Создание группы',
            'group.updated' => 'Изменение группы',
            'group.deleted' => 'Удаление группы',

            'discipline.created' => 'Создание дисциплины',
            'discipline.updated' => 'Изменение дисциплины',
            'discipline.deleted' => 'Удаление дисциплины',

            'work_type.created' => 'Создание вида работы',
            'work_type.updated' => 'Изменение вида работы',
            'work_type.deleted' => 'Удаление вида работы',

            'curriculum.created' => 'Создание учебного плана',
            'curriculum.updated' => 'Изменение учебного плана',
            'curriculum.deleted' => 'Удаление учебного плана',

            'module.created' => 'Создание модуля',
            'module.updated' => 'Изменение модуля',
            'module.deleted' => 'Удаление модуля',

            'teacher_assignment.created' => 'Закрепление дисциплины',
            'teacher_assignment.deleted' => 'Открепление дисциплины',

            'grade.created' => 'Создание оценки',
            'grade.updated' => 'Изменение оценки',
            'grade.deleted' => 'Удаление оценки',
            'grade.bulk_imported' => 'Массовый ввод оценок',

            'period.created' => 'Создание периода',
            'period.updated' => 'Изменение периода',
            'period.deleted' => 'Удаление периода',
            'period.opened' => 'Открытие периода',
            'period.closed' => 'Закрытие периода',

            'weight.created' => 'Создание весового коэффициента',
            'weight.updated' => 'Изменение весового коэффициента',
            'weight.deleted' => 'Удаление весового коэффициента',
            'weight.approved' => 'Утверждение весов',

            'import.users' => 'Импорт пользователей',
            'import.grades' => 'Импорт оценок',

            'export.report' => 'Экспорт отчёта',
        ];
    }

    public static function labelFor(string $action): string
    {
        return self::labels()[$action] ?? $action;
    }
}
