<?php

namespace App\Services\Import;

use App\Jobs\RecalculateRatingsJob;
use App\Models\Grade;
use App\Models\ImportLog;
use App\Models\Module;
use App\Models\RatingPeriod;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\WorkType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GradeImportService
{
    private const MAX_ROWS = 500;

    public function __construct(
        private readonly SpreadsheetReader $reader,
    ) {}

    /**
     * Предпросмотр: ничего не сохраняет, возвращает массив строк.
     */
    public function preview(
        string $filePath,
        string $originalName,
        int $teacherId,
        int $moduleId,
        int $workTypeId,
        int $periodId,
        string $dateAssigned,
    ): array {
        $context = $this->validateContext($teacherId, $moduleId, $workTypeId, $periodId);
        $rows = $this->readAndValidateRows($filePath, $originalName, $context, $dateAssigned);

        $valid = 0;
        $invalid = 0;
        $cleanRows = [];

        foreach ($rows as $r) {
            if ($r['status'] === 'error') {
                $invalid++;
            } else {
                $valid++;
            }
            unset($r['_student']);
            $cleanRows[] = $r;
        }

        return [
            'dry_run' => true,
            'summary' => [
                'total' => count($cleanRows),
                'valid' => $valid,
                'invalid' => $invalid,
            ],
            'rows' => $cleanRows,
        ];
    }

    /**
     * Реальный импорт: сохраняет ok/overwrite, пропускает error.
     */
    public function import(
        string $filePath,
        string $originalName,
        int $teacherId,
        int $initiatorId,
        int $moduleId,
        int $workTypeId,
        int $periodId,
        string $dateAssigned,
    ): ImportResult {
        $context = $this->validateContext($teacherId, $moduleId, $workTypeId, $periodId);
        $rows = $this->readAndValidateRows($filePath, $originalName, $context, $dateAssigned);

        $result = new ImportResult();
        $savedStudentIds = [];

        foreach ($rows as $row) {
            if ($row['status'] === 'error') {
                $result->addError($row['row'], null, $row['message']);
                continue;
            }

            /** @var Student $student */
            $student = $row['_student'];

            try {
                DB::transaction(function () use ($student, $context, $row, $dateAssigned) {
                    Grade::updateOrCreate(
                        [
                            'student_id' => $student->id,
                            'module_id' => $context['module']->id,
                            'work_type_id' => $context['workType']->id,
                            'period_id' => $context['period']->id,
                        ],
                        [
                            'teacher_id' => $context['teacher']->id,
                            'value' => $row['value'],
                            'date_assigned' => $dateAssigned,
                            'weeks_late' => $row['weeks_late'],
                        ]
                    );
                });

                $result->saved++;
                $savedStudentIds[] = $student->id;
            } catch (\Throwable $e) {
                $result->addError($row['row'], null, 'Ошибка БД: ' . $e->getMessage());
            }
        }

        // Пересчёт рейтинга — батчем по группе
        if (!empty($savedStudentIds) && $context['group']) {
            RecalculateRatingsJob::dispatch(
                'group',
                $context['group']->id,
                $context['period']->id
            );
        }

        $this->log($originalName, $filePath, $initiatorId, $result);

        return $result;
    }

    /**
     * Валидация контекста импорта. Ошибки идут как 422 на соответствующие поля.
     *
     * @throws ValidationException
     */
    private function validateContext(
        int $teacherId,
        int $moduleId,
        int $workTypeId,
        int $periodId,
    ): array {
        $teacher = Teacher::find($teacherId);
        $module = Module::with('curriculum.group')->find($moduleId);
        $workType = WorkType::find($workTypeId);
        $period = RatingPeriod::find($periodId);

        if (!$teacher) {
            throw ValidationException::withMessages(['teacher_id' => ['Преподаватель не найден.']]);
        }
        if (!$module) {
            throw ValidationException::withMessages(['module_id' => ['Модуль не найден.']]);
        }
        if (!$workType) {
            throw ValidationException::withMessages(['work_type_id' => ['Вид работы не найден.']]);
        }
        if (!$period) {
            throw ValidationException::withMessages(['period_id' => ['Период не найден.']]);
        }

        if (!$period->isOpen()) {
            throw ValidationException::withMessages([
                'period_id' => ['Период закрыт — импорт оценок запрещён.'],
            ]);
        }

        $group = $module->curriculum?->group;
        $periodCourses = $period->courses ?? [];

        if ($group && !empty($periodCourses) && !in_array($group->current_course, $periodCourses, true)) {
            throw ValidationException::withMessages([
                'period_id' => ['Период не активен для курса этой группы.'],
            ]);
        }

        $hasAssignment = TeacherAssignment::where('teacher_id', $teacher->id)
            ->where('curriculum_id', $module->curriculum_id)
            ->where('period_id', $period->id)
            ->exists();

        if (!$hasAssignment) {
            throw ValidationException::withMessages([
                'period_id' => ['Преподаватель не привязан к этому плану в этом периоде.'],
            ]);
        }

        return compact('teacher', 'module', 'workType', 'period', 'group');
    }

    /**
     * Читает файл и валидирует строки. Файловые ошибки — ValidationException на file.
     *
     * @return array<int, array{row: int, record_book_number: string, full_name: ?string, value: ?int, weeks_late: int, existing_value: ?int, status: string, message: string, _student?: Student}>
     *
     * @throws ValidationException
     */
    private function readAndValidateRows(
        string $filePath,
        string $originalName,
        array $context,
        string $dateAssigned,
    ): array {
        $rows = $this->reader->read($filePath, $originalName);

        if (empty($rows)) {
            throw ValidationException::withMessages([
                'file' => ['Файл пуст или не содержит данных.'],
            ]);
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => ['Файл содержит больше ' . self::MAX_ROWS . ' строк.'],
            ]);
        }

        $first = $rows[0];
        $hasRb = isset($first['record_book_number']) || isset($first['номер_зачётки']) || isset($first['зачетка']);
        $hasValue = isset($first['value']) || isset($first['оценка']);

        if (!$hasRb || !$hasValue) {
            throw ValidationException::withMessages([
                'file' => ['В файле отсутствуют обязательные колонки: record_book_number, value.'],
            ]);
        }

        // Pass 1: валидация полей
        $parsed = [];
        $seenRb = [];

        foreach ($rows as $row) {
            $rowNum = (int) ($row['_row'] ?? 0);
            $rb = trim((string) ($row['record_book_number'] ?? $row['номер_зачётки'] ?? $row['зачетка'] ?? ''));
            $valueRaw = $row['value'] ?? $row['оценка'] ?? null;
            $weeksLateRaw = $row['weeks_late'] ?? $row['недель_просрочки'] ?? '0';

            $entry = [
                'row' => $rowNum,
                'record_book_number' => $rb,
                'value' => null,
                'weeks_late' => 0,
                'error' => null,
            ];

            if ($rb === '') {
                $entry['error'] = 'Номер зачётки обязателен.';
                $parsed[] = $entry;
                continue;
            }

            if (isset($seenRb[$rb])) {
                $entry['error'] = 'Дубликат зачётки в файле (уже была в строке ' . $seenRb[$rb] . ').';
                $parsed[] = $entry;
                continue;
            }
            $seenRb[$rb] = $rowNum;

            if ($valueRaw === null || trim((string) $valueRaw) === '') {
                $entry['error'] = 'Оценка обязательна.';
                $parsed[] = $entry;
                continue;
            }

            $valueStr = trim((string) $valueRaw);
            if (!preg_match('/^-?\d+$/', $valueStr)) {
                $entry['error'] = 'Оценка должна быть целым числом.';
                $parsed[] = $entry;
                continue;
            }
            $value = (int) $valueStr;
            if ($value < 0 || $value > 10) {
                $entry['error'] = 'Оценка должна быть от 0 до 10.';
                $parsed[] = $entry;
                continue;
            }

            $weeksLateStr = trim((string) ($weeksLateRaw !== '' ? $weeksLateRaw : '0'));
            if (!preg_match('/^-?\d+$/', $weeksLateStr)) {
                $entry['error'] = 'Недель просрочки должно быть целым числом.';
                $parsed[] = $entry;
                continue;
            }
            $weeksLate = (int) $weeksLateStr;
            if ($weeksLate < 0 || $weeksLate > 52) {
                $entry['error'] = 'Недель просрочки должно быть от 0 до 52.';
                $parsed[] = $entry;
                continue;
            }

            $entry['value'] = $value;
            $entry['weeks_late'] = $weeksLate;
            $parsed[] = $entry;
        }

        // Pass 2: подгрузка студентов и существующих оценок
        $rbs = array_unique(array_filter(array_column($parsed, 'record_book_number')));
        $students = empty($rbs)
            ? collect()
            : Student::with('user')->whereIn('record_book_number', $rbs)->get()->keyBy('record_book_number');

        $existingGrades = empty($students)
            ? collect()
            : Grade::whereIn('student_id', $students->pluck('id')->all())
            ->where('module_id', $context['module']->id)
            ->where('work_type_id', $context['workType']->id)
            ->where('period_id', $context['period']->id)
            ->get()
            ->keyBy('student_id');

        // Pass 3: сборка результата
        $result = [];
        foreach ($parsed as $p) {
            $record = [
                'row' => $p['row'],
                'record_book_number' => $p['record_book_number'],
                'full_name' => null,
                'value' => $p['value'],
                'weeks_late' => $p['weeks_late'],
                'existing_value' => null,
                'status' => 'error',
                'message' => '',
            ];

            if ($p['error'] !== null) {
                $record['message'] = $p['error'];
                $result[] = $record;
                continue;
            }

            /** @var Student|null $student */
            $student = $students->get($p['record_book_number']);
            if (!$student) {
                $record['message'] = "Студент с зачёткой '{$p['record_book_number']}' не найден.";
                $result[] = $record;
                continue;
            }

            $record['full_name'] = trim(
                "{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"
            );

            if ($context['group'] && $student->group_id !== $context['group']->id) {
                $record['message'] = 'Студент не входит в группу этого учебного плана.';
                $result[] = $record;
                continue;
            }

            $existing = $existingGrades->get($student->id);
            if ($existing) {
                $record['existing_value'] = (int) $existing->value;
                $record['status'] = 'overwrite';
            } else {
                $record['status'] = 'ok';
            }

            $record['_student'] = $student;
            $result[] = $record;
        }

        return $result;
    }

    private function log(string $originalName, string $filePath, int $userId, ImportResult $result): void
    {
        ImportLog::create([
            'user_id' => $userId,
            'import_type' => ImportLog::TYPE_GRADES,
            'file_name' => $originalName,
            'file_path' => $filePath,
            'file_size' => @filesize($filePath) ?: null,
            'status' => $result->status(),
            'saved_count' => $result->saved,
            'failed_count' => $result->failed,
            'error_details' => $result->errors,
        ]);
    }
}
