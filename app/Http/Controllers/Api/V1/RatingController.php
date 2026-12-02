<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\FinalRating;
use App\Models\TeacherAssignment;
use App\Http\Controllers\Controller;
use App\Http\Resources\CumulativeRatingResource;
use App\Http\Resources\FinalRatingResource;
use App\Http\Resources\ModuleRatingResource;
use App\Http\Resources\StudentRatingCardResource;
use App\Models\CumulativeRating;
use App\Models\WeightCoefficient;
use App\Models\Group;
use App\Models\Module;
use App\Models\Grade;
use App\Models\Curriculum;
use App\Models\ModuleRating;
use App\Models\RatingPeriod;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RatingController extends Controller
{

    public function comparison(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('view', $student);

        $user = $request->user();
        $student->load(['user', 'group']);

        // Dean — только свой факультет
        if ($user->isDean() && $student->group?->faculty_id !== $user->deanEmployee?->faculty_id) {
            return response()->json(['message' => 'Доступ к чужому факультету запрещён.'], 403);
        }

        // Период: явно или последний факультета студента
        $periodId = $request->query('period_id');
        $period = $periodId
            ? RatingPeriod::find($periodId)
            : ($student->group
                ? RatingPeriod::where('faculty_id', $student->group->faculty_id)
                ->orderByDesc('academic_year')
                ->orderByDesc('semester')
                ->first()
                : null);

        if (!$period) {
            return response()->json(['message' => 'Период не найден.'], 404);
        }

        // Own cumulative_rating
        $ownCum = CumulativeRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->first();
        $ownRating = $ownCum ? (float) $ownCum->calculated_value : null;

        // Places (всегда {rank, total}, rank = null без рейтинга)
        $places = $this->comparisonPlaces($student, $period);

        // Averages
        $groupId = $student->group_id;
        $facultyId = $student->group?->faculty_id;
        $enrollmentYear = $student->group?->enrollment_year;

        $averages = [
            'group' => $groupId ? $this->averageForStudents(
                CumulativeRating::where('period_id', $period->id)
                    ->whereHas('student', fn($q) => $q->where('group_id', $groupId))
            ) : ['avg_rating' => null, 'students_count' => 0],
            'course' => ($enrollmentYear && $facultyId) ? $this->averageForStudents(
                CumulativeRating::where('period_id', $period->id)
                    ->whereHas('student.group', fn($q) => $q
                        ->where('enrollment_year', $enrollmentYear)
                        ->where('faculty_id', $facultyId))
            ) : ['avg_rating' => null, 'students_count' => 0],
            'faculty' => $facultyId ? $this->averageForStudents(
                CumulativeRating::where('period_id', $period->id)
                    ->whereHas('student.group', fn($q) => $q->where('faculty_id', $facultyId))
            ) : ['avg_rating' => null, 'students_count' => 0],
        ];

        // Disciplines — по FinalRating студента
        $ownFinals = FinalRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->with('curriculum.discipline')
            ->get();

        $disciplines = [];
        foreach ($ownFinals as $fin) {
            $curr = $fin->curriculum;
            if (!$curr || !$curr->discipline) {
                continue;
            }
            $disciplineId = $curr->discipline_id;

            // Group avg — по тому же curriculum
            $groupAvg = $this->averageValue(
                FinalRating::where('period_id', $period->id)
                    ->where('curriculum_id', $curr->id)
                    ->whereHas('student', fn($q) => $q->where('status', Student::STATUS_ACTIVE))
            );

            // Course avg — та же дисциплина, параллель того же факультета
            $courseAvg = ($enrollmentYear && $facultyId)
                ? $this->averageValue(
                    FinalRating::where('period_id', $period->id)
                        ->whereHas('curriculum', fn($q) => $q->where('discipline_id', $disciplineId))
                        ->whereHas('student.group', fn($q) => $q
                            ->where('enrollment_year', $enrollmentYear)
                            ->where('faculty_id', $facultyId))
                        ->whereHas('student', fn($q) => $q->where('status', Student::STATUS_ACTIVE))
                )
                : null;

            $disciplines[] = [
                'curriculum_id' => $curr->id,
                'discipline_name' => $curr->discipline->name,
                'own_rating' => (float) $fin->calculated_value,
                'group_avg' => $groupAvg,
                'course_avg' => $courseAvg,
            ];
        }

        // insufficient_data: ни одна из выборок не даёт среднего
        $insufficient = $averages['group']['avg_rating'] === null
            && $averages['course']['avg_rating'] === null
            && $averages['faculty']['avg_rating'] === null;

        return response()->json([
            'data' => [
                'period' => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'status' => $period->status,
                ],
                'own' => [
                    'cumulative_rating' => $ownRating,
                    'places' => $places,
                ],
                'averages' => $averages,
                'disciplines' => $disciplines,
                'insufficient_data' => $insufficient,
            ],
        ]);
    }

    /**
     * Места в группе/курсе/факультете. Всегда {rank, total}, rank=null без рейтинга.
     */
    private function comparisonPlaces(Student $student, RatingPeriod $period): array
    {
        if (!$student->group) {
            $empty = ['rank' => null, 'total' => 0];
            return ['group' => $empty, 'course' => $empty, 'faculty' => $empty];
        }

        $value = (float) (CumulativeRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->value('calculated_value') ?? 0);

        $groupTotal = CumulativeRating::where('period_id', $period->id)
            ->whereHas('student', fn($q) => $q->where('group_id', $student->group_id))
            ->count();

        $courseTotal = CumulativeRating::where('period_id', $period->id)
            ->whereHas('student.group', fn($q) => $q
                ->where('enrollment_year', $student->group->enrollment_year)
                ->where('faculty_id', $student->group->faculty_id))
            ->count();

        $facultyTotal = CumulativeRating::where('period_id', $period->id)
            ->whereHas('student.group', fn($q) => $q->where('faculty_id', $student->group->faculty_id))
            ->count();

        if ($value <= 0) {
            return [
                'group' => ['rank' => null, 'total' => $groupTotal],
                'course' => ['rank' => null, 'total' => $courseTotal],
                'faculty' => ['rank' => null, 'total' => $facultyTotal],
            ];
        }

        $groupRank = CumulativeRating::where('period_id', $period->id)
            ->whereHas('student', fn($q) => $q->where('group_id', $student->group_id))
            ->where('calculated_value', '>', $value)
            ->count() + 1;

        $courseRank = CumulativeRating::where('period_id', $period->id)
            ->whereHas('student.group', fn($q) => $q
                ->where('enrollment_year', $student->group->enrollment_year)
                ->where('faculty_id', $student->group->faculty_id))
            ->where('calculated_value', '>', $value)
            ->count() + 1;

        $facultyRank = CumulativeRating::where('period_id', $period->id)
            ->whereHas('student.group', fn($q) => $q->where('faculty_id', $student->group->faculty_id))
            ->where('calculated_value', '>', $value)
            ->count() + 1;

        return [
            'group' => ['rank' => $groupRank, 'total' => $groupTotal],
            'course' => ['rank' => $courseRank, 'total' => $courseTotal],
            'faculty' => ['rank' => $facultyRank, 'total' => $facultyTotal],
        ];
    }

    /**
     * Среднее и количество по CumulativeRating. avg = null если count < 3.
     */
    private function averageForStudents($query): array
    {
        $count = (clone $query)->count();
        if ($count < 3) {
            return ['avg_rating' => null, 'students_count' => $count];
        }
        $avg = (float) $query->avg('calculated_value');
        return ['avg_rating' => round($avg, 1), 'students_count' => $count];
    }

    public function history(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('view', $student);

        $user = $request->user();
        $student->load(['user', 'group']);

        // Dean — только свой факультет
        if ($user->isDean() && $student->group?->faculty_id !== $user->deanEmployee?->faculty_id) {
            return response()->json(['message' => 'Доступ к чужому факультету запрещён.'], 403);
        }

        $limit = max(1, min((int) $request->query('limit', 12), 50));

        // Студент без группы — 200 с пустым items
        if (!$student->group) {
            return response()->json([
                'data' => [
                    'student' => [
                        'id' => $student->id,
                        'full_name' => trim(
                            "{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"
                        ),
                    ],
                    'items' => [],
                ],
            ]);
        }

        $currentCourse = $student->group->current_course;
        $facultyId = $student->group->faculty_id;

        // Периоды факультета, где courses содержит current_course
        $periods = RatingPeriod::where('faculty_id', $facultyId)
            ->whereJsonContains('courses', $currentCourse)
            ->orderByDesc('academic_year')
            ->orderByDesc('semester')
            ->limit($limit)
            ->get();

        if ($periods->isEmpty()) {
            return response()->json([
                'data' => [
                    'student' => [
                        'id' => $student->id,
                        'full_name' => trim(
                            "{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"
                        ),
                    ],
                    'items' => [],
                ],
            ]);
        }

        $periodIds = $periods->pluck('id')->all();

        // CumulativeRating студента по этим периодам — одним запросом
        $ownRatings = CumulativeRating::where('student_id', $student->id)
            ->whereIn('period_id', $periodIds)
            ->get()
            ->keyBy('period_id');

        // is_admitted_anywhere: для каждого периода — все ли FinalRating admitted
        $admittedByPeriod = FinalRating::where('student_id', $student->id)
            ->whereIn('period_id', $periodIds)
            ->selectRaw('period_id, COUNT(*) as total, SUM(CASE WHEN is_admitted THEN 1 ELSE 0 END) as admitted')
            ->groupBy('period_id')
            ->get()
            ->mapWithKeys(fn($row) => [
                $row->period_id => ((int) $row->total > 0 && (int) $row->total === (int) $row->admitted),
            ]);

        // Тоталы для мест — 3 запроса с group by period_id (оптимизация против N+1)
        $groupTotals = $this->countByPeriod($periodIds, [
            'type' => 'group',
            'group_id' => $student->group_id,
        ]);
        $courseTotals = $this->countByPeriod($periodIds, [
            'type' => 'course',
            'enrollment_year' => $student->group->enrollment_year,
            'faculty_id' => $facultyId,
        ]);
        $facultyTotals = $this->countByPeriod($periodIds, [
            'type' => 'faculty',
            'faculty_id' => $facultyId,
        ]);

        $items = [];

        foreach ($periods as $period) {
            $own = $ownRatings->get($period->id);
            $ownValue = $own ? (float) $own->calculated_value : null;

            $places = $this->buildHistoryPlaces(
                $period->id,
                $ownValue,
                $student->group_id,
                $student->group->enrollment_year,
                $facultyId,
                $groupTotals,
                $courseTotals,
                $facultyTotals
            );

            $items[] = [
                'period' => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'academic_year' => $period->academic_year,
                    'semester' => $period->semester,
                    'status' => $period->status,
                    'start_date' => $period->start_date?->toDateString(),
                ],
                'cumulative_rating' => $ownValue !== null ? round($ownValue, 1) : null,
                'disciplines_count' => $own?->disciplines_count ?? 0,
                'is_admitted_anywhere' => $admittedByPeriod->get($period->id, false),
                'places' => $places,
            ];
        }

        return response()->json([
            'data' => [
                'student' => [
                    'id' => $student->id,
                    'full_name' => trim(
                        "{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"
                    ),
                ],
                'items' => $items,
            ],
        ]);
    }

    /**
     * Подсчёт total по каждому period_id одним запросом.
     */
    private function countByPeriod(array $periodIds, array $scope): array
    {
        $query = CumulativeRating::whereIn('period_id', $periodIds);

        if ($scope['type'] === 'group') {
            $query->whereHas('student', fn($q) => $q->where('group_id', $scope['group_id']));
        } elseif ($scope['type'] === 'course') {
            $query->whereHas('student.group', fn($q) => $q
                ->where('enrollment_year', $scope['enrollment_year'])
                ->where('faculty_id', $scope['faculty_id']));
        } elseif ($scope['type'] === 'faculty') {
            $query->whereHas('student.group', fn($q) => $q->where('faculty_id', $scope['faculty_id']));
        }

        return $query
            ->selectRaw('period_id, COUNT(*) as cnt')
            ->groupBy('period_id')
            ->pluck('cnt', 'period_id')
            ->all();
    }

    /**
     * Места для периода. Если ownValue = null → rank = null, total из кэша.
     */
    private function buildHistoryPlaces(
        int $periodId,
        ?float $ownValue,
        int $groupId,
        int $enrollmentYear,
        int $facultyId,
        array $groupTotals,
        array $courseTotals,
        array $facultyTotals,
    ): array {
        $groupTotal = (int) ($groupTotals[$periodId] ?? 0);
        $courseTotal = (int) ($courseTotals[$periodId] ?? 0);
        $facultyTotal = (int) ($facultyTotals[$periodId] ?? 0);

        if ($ownValue === null || $ownValue <= 0) {
            return [
                'group' => ['rank' => null, 'total' => $groupTotal],
                'course' => ['rank' => null, 'total' => $courseTotal],
                'faculty' => ['rank' => null, 'total' => $facultyTotal],
            ];
        }

        $groupRank = CumulativeRating::where('period_id', $periodId)
            ->whereHas('student', fn($q) => $q->where('group_id', $groupId))
            ->where('calculated_value', '>', $ownValue)
            ->count() + 1;

        $courseRank = CumulativeRating::where('period_id', $periodId)
            ->whereHas('student.group', fn($q) => $q
                ->where('enrollment_year', $enrollmentYear)
                ->where('faculty_id', $facultyId))
            ->where('calculated_value', '>', $ownValue)
            ->count() + 1;

        $facultyRank = CumulativeRating::where('period_id', $periodId)
            ->whereHas('student.group', fn($q) => $q->where('faculty_id', $facultyId))
            ->where('calculated_value', '>', $ownValue)
            ->count() + 1;

        return [
            'group' => ['rank' => $groupRank, 'total' => $groupTotal],
            'course' => ['rank' => $courseRank, 'total' => $courseTotal],
            'faculty' => ['rank' => $facultyRank, 'total' => $facultyTotal],
        ];
    }

    /**
     * Среднее по FinalRating. null если count < 3.
     */
    private function averageValue($query): ?float
    {
        $count = (clone $query)->count();
        if ($count < 3) {
            return null;
        }
        $avg = (float) $query->avg('calculated_value');
        return round($avg, 1);
    }
    /**
     * GET /ratings/students/{student}
     * Карточка студента: R_сов, разбивка по дисциплинам и модулям, места.
     */
    public function student(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('view', $student);

        $period = $this->resolvePeriod($request);
        if (!$period) {
            return response()->json(['message' => 'Период не найден.'], 404);
        }

        $cumulative = CumulativeRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->first();

        $finals = FinalRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->with(['curriculum.discipline', 'curriculum.group'])
            ->get();

        $moduleRatings = ModuleRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->with('module')
            ->get();

        // Преподаватели по каждому curriculum
        $assignments = TeacherAssignment::where('period_id', $period->id)
            ->whereIn('curriculum_id', $finals->pluck('curriculum_id')->all())
            ->with('teacher.user')
            ->get()
            ->keyBy('curriculum_id');

        $places = $this->calculatePlaces($student, $period);

        return response()->json([
            'data' => new StudentRatingCardResource((object) [
                'student' => $student->load('user', 'group'),
                'period' => $period,
                'cumulative' => $cumulative,
                'finals' => $finals,
                'modules' => $moduleRatings,
                'places' => $places,
                'assignments' => $assignments,
            ]),
        ]);
    }

    public function curriculum(Request $request, Curriculum $curriculum): JsonResponse
    {
        $user = $request->user();
        $curriculum->load(['discipline', 'group']);

        $period = $this->resolvePeriod($request, $user, $curriculum->group->faculty_id);
        if (!$period) {
            return response()->json(['message' => 'Нет доступных периодов.'], 404);
        }

        // Access check
        if ($user->isTeacher()) {
            $hasAssignment = TeacherAssignment::where('teacher_id', $user->teacher?->id)
                ->where('curriculum_id', $curriculum->id)
                ->where('period_id', $period->id)
                ->exists();

            if (!$hasAssignment) {
                return response()->json(['message' => 'Доступ запрещён.'], 403);
            }
        } elseif ($user->isDean()) {
            if ($user->deanEmployee?->faculty_id !== $curriculum->group->faculty_id) {
                return response()->json(['message' => 'Доступ запрещён.'], 403);
            }
        } elseif (!$user->isAdmin()) {
            return response()->json(['message' => 'Доступ запрещён.'], 403);
        }

        // Модули
        $modules = Module::where('curriculum_id', $curriculum->id)
            ->orderBy('order_number')
            ->get(['id', 'name', 'order_number']);
        $moduleIds = $modules->pluck('id')->all();

        // Активные студенты группы
        $students = Student::where('group_id', $curriculum->group_id)
            ->where('status', Student::STATUS_ACTIVE)
            ->with('user')
            ->get();
        $studentIds = $students->pluck('id')->all();

        // Кол-во оценок по (студент, модуль) — чтобы отличить null от 0
        $gradeCounts = Grade::whereIn('student_id', $studentIds)
            ->whereIn('module_id', $moduleIds)
            ->where('period_id', $period->id)
            ->selectRaw('student_id, module_id, COUNT(*) as cnt')
            ->groupBy('student_id', 'module_id')
            ->get()
            ->groupBy('student_id');

        // Модульные и итоговые рейтинги из БД
        $dbModuleRatings = ModuleRating::whereIn('student_id', $studentIds)
            ->whereIn('module_id', $moduleIds)
            ->where('period_id', $period->id)
            ->get()
            ->groupBy('student_id');

        $dbFinalRatings = FinalRating::whereIn('student_id', $studentIds)
            ->where('curriculum_id', $curriculum->id)
            ->where('period_id', $period->id)
            ->get()
            ->keyBy('student_id');

        // Строим строки
        $rows = [];
        foreach ($students as $student) {
            $studentCounts = $gradeCounts->get($student->id, collect())->keyBy('module_id');
            $hasAnyGrade = (int) $studentCounts->sum('cnt') > 0;

            $moduleRatingsArr = [];
            foreach ($modules as $module) {
                $cnt = (int) ($studentCounts->get($module->id)?->cnt ?? 0);

                if ($cnt === 0) {
                    $moduleRatingsArr[] = [
                        'module_id' => $module->id,
                        'module_rating' => null,
                    ];
                } else {
                    $dbMr = $dbModuleRatings->get($student->id, collect())
                        ->firstWhere('module_id', $module->id);
                    $moduleRatingsArr[] = [
                        'module_id' => $module->id,
                        'module_rating' => $dbMr ? (float) $dbMr->calculated_value : 0.0,
                    ];
                }
            }

            $dbFinal = $dbFinalRatings->get($student->id);

            if (!$hasAnyGrade) {
                $finalRating = null;
                $isAdmitted = false;
            } else {
                $finalRating = $dbFinal ? (float) $dbFinal->calculated_value : null;
                $isAdmitted = $dbFinal ? (bool) $dbFinal->is_admitted : false;
            }

            $rows[] = [
                'student_id' => $student->id,
                'full_name' => trim("{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"),
                'record_book_number' => $student->record_book_number,
                'module_ratings' => $moduleRatingsArr,
                'final_rating' => $finalRating,
                'is_admitted' => $isAdmitted,
                'rank' => null,
            ];
        }

        // Ранги: только для студентов с final_rating !== null, по desc
        $rankableIdx = [];
        foreach ($rows as $i => $r) {
            if ($r['final_rating'] !== null) {
                $rankableIdx[] = ['idx' => $i, 'final' => $r['final_rating']];
            }
        }
        usort($rankableIdx, fn($a, $b) => $b['final'] <=> $a['final']);
        $rank = 1;
        foreach ($rankableIdx as $item) {
            $rows[$item['idx']]['rank'] = $rank++;
        }

        // Сортировка
        $sortBy = $request->query('sort_by', 'rank');
        $sortDir = strtolower($request->query('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $ranked = [];
        $unranked = [];
        foreach ($rows as $r) {
            if ($r['rank'] !== null) {
                $ranked[] = $r;
            } else {
                $unranked[] = $r;
            }
        }

        usort($ranked, function ($a, $b) use ($sortBy, $sortDir) {
            $cmp = match ($sortBy) {
                'full_name' => strcmp($a['full_name'], $b['full_name']),
                'final_rating' => $a['final_rating'] <=> $b['final_rating'],
                default => $a['rank'] <=> $b['rank'],
            };
            return $sortDir === 'desc' ? -$cmp : $cmp;
        });

        // Студенты без ранга — всегда в конце, по full_name asc
        usort($unranked, fn($a, $b) => strcmp($a['full_name'], $b['full_name']));

        $sorted = array_merge($ranked, $unranked);

        // Summary
        $finalsForAvg = array_values(array_filter(
            array_column($sorted, 'final_rating'),
            fn($v) => $v !== null
        ));
        $avgRating = !empty($finalsForAvg)
            ? round(array_sum($finalsForAvg) / count($finalsForAvg), 4)
            : 0.0;

        $admittedCount = count(array_filter($sorted, fn($r) => $r['is_admitted'] === true));
        $notAdmittedCount = count($sorted) - $admittedCount;

        return response()->json([
            'data' => [
                'curriculum' => [
                    'id' => $curriculum->id,
                    'course_number' => (int) $curriculum->course_number,
                    'semester_number' => (int) $curriculum->semester_number,
                    'discipline' => [
                        'id' => $curriculum->discipline->id,
                        'name' => $curriculum->discipline->name,
                        'code' => $curriculum->discipline->code,
                    ],
                    'group' => [
                        'id' => $curriculum->group->id,
                        'name' => $curriculum->group->name,
                        'current_course' => $curriculum->group->current_course,
                    ],
                ],
                'period' => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'status' => $period->status,
                ],
                'modules' => $modules->map(fn($m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'order_number' => (int) $m->order_number,
                ])->all(),
                'students' => $sorted,
                'summary' => [
                    'students_count' => count($sorted),
                    'avg_rating' => $avgRating,
                    'admitted_count' => $admittedCount,
                    'not_admitted_count' => $notAdmittedCount,
                ],
            ],
        ]);
    }

    /**
     * GET /ratings/groups/{group}
     * Рейтинговый список группы за период.
     */
    public function group(Request $request, Group $group): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\Student::class);

        $period = $this->resolvePeriod($request);
        if (!$period) {
            return response()->json(['message' => 'Период не найден.'], 404);
        }

        $rows = CumulativeRating::query()
            ->where('period_id', $period->id)
            ->whereHas('student', fn($q) => $q->where('group_id', $group->id))
            ->with('student.user')
            ->orderByDesc('calculated_value')
            ->get();

        // Нумерация на лету
        $ranked = $rows->values()->map(function ($row, $idx) {
            return [
                'rank' => $idx + 1,
                'student_id' => $row->student_id,
                'full_name' => trim(
                    "{$row->student->user->last_name} {$row->student->user->first_name} {$row->student->user->middle_name}"
                ),
                'record_book_number' => $row->student->record_book_number,
                'cumulative_value' => (float) $row->calculated_value,
                'disciplines_count' => $row->disciplines_count,
            ];
        });

        return response()->json([
            'data' => [
                'group' => ['id' => $group->id, 'name' => $group->name],
                'period' => ['id' => $period->id, 'name' => $period->name],
                'students' => $ranked,
            ],
        ]);
    }

    /**
     * GET /ratings/faculties/{facultyId}
     * Рейтинговый список факультета (по группам или общий).
     */
    public function faculty(Request $request, int $facultyId): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\Student::class);

        $period = $this->resolvePeriod($request);
        if (!$period) {
            return response()->json(['message' => 'Период не найден.'], 404);
        }

        if ($period->faculty_id !== $facultyId) {
            return response()->json(['message' => 'Период относится к другому факультету.'], 422);
        }

        $query = CumulativeRating::query()
            ->where('period_id', $period->id)
            ->whereHas('student.group', fn($q) => $q->where('faculty_id', $facultyId))
            ->with(['student.user', 'student.group'])
            ->orderByDesc('calculated_value');

        if ($groupId = $request->query('group_id')) {
            $query->whereHas('student', fn($q) => $q->where('group_id', $groupId));
        }

        $rows = $query->limit(500)->get(); // sanity limit

        $ranked = $rows->values()->map(function ($row, $idx) {
            return [
                'rank' => $idx + 1,
                'student_id' => $row->student_id,
                'full_name' => trim(
                    "{$row->student->user->last_name} {$row->student->user->first_name} {$row->student->user->middle_name}"
                ),
                'group_name' => $row->student->group->name,
                'cumulative_value' => (float) $row->calculated_value,
            ];
        });

        return response()->json([
            'data' => [
                'faculty_id' => $facultyId,
                'period' => ['id' => $period->id, 'name' => $period->name],
                'students' => $ranked,
            ],
        ]);
    }

    /**
     * GET /ratings/top?scope=faculty&limit=10
     */
    public function top(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', \App\Models\Student::class);

        $period = $this->resolvePeriod($request);
        if (!$period) {
            return response()->json(['message' => 'Период не найден.'], 404);
        }

        $limit = max(1, min((int) $request->query('limit', 10), 100));

        $rows = CumulativeRating::query()
            ->where('period_id', $period->id)
            ->with(['student.user', 'student.group'])
            ->orderByDesc('calculated_value')
            ->limit($limit)
            ->get();

        $ranked = $rows->values()->map(fn($row, $idx) => [
            'rank' => $idx + 1,
            'student_id' => $row->student_id,
            'full_name' => trim(
                "{$row->student->user->last_name} {$row->student->user->first_name} {$row->student->user->middle_name}"
            ),
            'group_name' => $row->student->group->name,
            'cumulative_value' => (float) $row->calculated_value,
        ]);

        return response()->json([
            'data' => [
                'period' => ['id' => $period->id, 'name' => $period->name],
                'top' => $ranked,
            ],
        ]);
    }

    /**
     * Разрешение периода: ?period_id=N или активный период факультета студента.
     */
    private function resolvePeriod(Request $request): ?RatingPeriod
    {
        if ($periodId = $request->query('period_id')) {
            return RatingPeriod::find($periodId);
        }

        $user = $request->user();

        // Для студента — факультет его группы
        if ($user->isStudent() && $user->student?->group) {
            return RatingPeriod::where('faculty_id', $user->student->group->faculty_id)
                ->orderByDesc('academic_year')
                ->orderByDesc('semester')
                ->first();
        }

        // Для декана — его факультет
        if ($user->isDean() && $user->deanEmployee) {
            return RatingPeriod::where('faculty_id', $user->deanEmployee->faculty_id)
                ->orderByDesc('academic_year')
                ->orderByDesc('semester')
                ->first();
        }

        // Для остальных — последний период
        return RatingPeriod::orderByDesc('academic_year')->orderByDesc('semester')->first();
    }

    /**
     * Места студента в группе/курсе/факультете.
     */
    private function calculatePlaces(Student $student, RatingPeriod $period): array
    {
        if (!$student->group) {
            return ['group' => null, 'course' => null, 'faculty' => null];
        }

        $studentValue = (float) (CumulativeRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->value('calculated_value') ?? 0);

        if ($studentValue <= 0) {
            return ['group' => null, 'course' => null, 'faculty' => null];
        }

        $groupRank = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->where('cr.period_id', $period->id)
            ->where('s.group_id', $student->group_id)
            ->where('cr.calculated_value', '>', $studentValue)
            ->count() + 1;

        $groupTotal = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->where('cr.period_id', $period->id)
            ->where('s.group_id', $student->group_id)
            ->count();

        // Курс: группы с тем же enrollment_year
        $enrollmentYear = $student->group->enrollment_year;

        $courseRank = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('cr.period_id', $period->id)
            ->where('g.enrollment_year', $enrollmentYear)
            ->where('cr.calculated_value', '>', $studentValue)
            ->count() + 1;

        $courseTotal = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('cr.period_id', $period->id)
            ->where('g.enrollment_year', $enrollmentYear)
            ->count();

        // Факультет
        $facultyRank = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('cr.period_id', $period->id)
            ->where('g.faculty_id', $student->group->faculty_id)
            ->where('cr.calculated_value', '>', $studentValue)
            ->count() + 1;

        $facultyTotal = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('cr.period_id', $period->id)
            ->where('g.faculty_id', $student->group->faculty_id)
            ->count();

        return [
            'group' => ['rank' => $groupRank, 'total' => $groupTotal],
            'course' => ['rank' => $courseRank, 'total' => $courseTotal],
            'faculty' => ['rank' => $facultyRank, 'total' => $facultyTotal],
        ];
    }

    public function studentDisciplineDetail(Request $request, Student $student, Curriculum $curriculum): JsonResponse
    {
        Gate::authorize('view', $student);

        $period = $this->resolvePeriod($request);
        if (!$period) {
            return response()->json(['message' => 'Период не найден.'], 404);
        }

        $curriculum->load(['discipline', 'group']);

        // Модули
        $modules = Module::where('curriculum_id', $curriculum->id)
            ->orderBy('order_number')
            ->get();

        $moduleIds = $modules->pluck('id')->all();

        // Веса модулей
        $moduleWeights = WeightCoefficient::where('period_id', $period->id)
            ->where('curriculum_id', $curriculum->id)
            ->where('level', WeightCoefficient::LEVEL_MODULE)
            ->get()
            ->keyBy('module_id');

        // Веса работ по модулям (work-level)
        $workWeights = WeightCoefficient::where('period_id', $period->id)
            ->where('curriculum_id', $curriculum->id)
            ->where('level', WeightCoefficient::LEVEL_WORK)
            ->with('workType')
            ->get()
            ->groupBy('module_id');

        // Оценки студента
        $grades = Grade::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->whereIn('module_id', $moduleIds)
            ->with(['workType', 'comments.teacher.user'])
            ->get()
            ->groupBy('module_id');

        // Модульные рейтинги
        $moduleRatings = ModuleRating::where('student_id', $student->id)
            ->where('period_id', $period->id)
            ->whereIn('module_id', $moduleIds)
            ->get()
            ->keyBy('module_id');

        // Итоговый рейтинг
        $finalRating = FinalRating::where('student_id', $student->id)
            ->where('curriculum_id', $curriculum->id)
            ->where('period_id', $period->id)
            ->first();

        // Есть ли вообще оценки в этом curriculum
        $hasAnyGradesInCurriculum = $grades->sum(fn($g) => $g->count()) > 0;

        if (!$hasAnyGradesInCurriculum) {
            $finalValue = null;
            $isAdmitted = false;
        } elseif ($finalRating) {
            $finalValue = (float) $finalRating->calculated_value;
            $isAdmitted = (bool) $finalRating->is_admitted;
        } else {
            $finalValue = null;
            $isAdmitted = false;
        }

        // Сборка модулей
        $modulesData = [];
        foreach ($modules as $module) {
            $moduleWork = $workWeights->get($module->id, collect());
            $moduleGrades = $grades->get($module->id, collect())->keyBy('work_type_id');

            // Список work_type_id: из весов, а если весов нет — из оценок
            $workTypeIds = $moduleWork->pluck('work_type_id')->all();
            if (empty($workTypeIds)) {
                $workTypeIds = $moduleGrades->keys()->all();
            }

            $works = [];
            foreach ($workTypeIds as $wtId) {
                $workWeight = $moduleWork->firstWhere('work_type_id', $wtId);
                $grade = $moduleGrades->get($wtId);
                $workType = $workWeight?->workType ?? $grade?->workType;

                $works[] = [
                    'work_type' => $workType ? [
                        'id' => $workType->id,
                        'name' => $workType->name,
                        'code' => $workType->code,
                    ] : null,
                    'weight_value' => $workWeight ? (float) $workWeight->weight_value : null,
                    'deadline_date' => $workWeight?->deadline_date?->toDateString(),
                    'grade' => $grade ? [
                        'id' => $grade->id,
                        'value' => (int) $grade->value,
                        'weeks_late' => (int) $grade->weeks_late,
                        'date_assigned' => $grade->date_assigned?->toDateString(),
                        'teacher_id' => $grade->teacher_id,
                    ] : null,
                    'comments' => $grade
                        ? $grade->comments->map(fn($c) => [
                            'id' => $c->id,
                            'teacher_id' => $c->teacher_id,
                            'comment_text' => $c->comment_text,
                            'created_at' => $c->created_at?->toIso8601String(),
                            'updated_at' => $c->updated_at?->toIso8601String(),
                            'teacher' => $c->teacher ? [
                                'id' => $c->teacher->id,
                                'full_name' => trim(
                                    "{$c->teacher->user->last_name} {$c->teacher->user->first_name} {$c->teacher->user->middle_name}"
                                ),
                            ] : null,
                        ])->values()->all()
                        : [],
                ];
            }

            // module_rating: null если нет оценок, иначе из БД (или 0)
            $hasGrades = $moduleGrades->isNotEmpty();
            $mr = $moduleRatings->get($module->id);
            $moduleRating = $hasGrades ? ($mr ? (float) $mr->calculated_value : 0.0) : null;

            $moduleWeight = $moduleWeights->get($module->id);

            $modulesData[] = [
                'id' => $module->id,
                'name' => $module->name,
                'order_number' => (int) $module->order_number,
                'weight_value' => $moduleWeight ? (float) $moduleWeight->weight_value : null,
                'module_rating' => $moduleRating,
                'works' => $works,
            ];
        }

        return response()->json([
            'data' => [
                'student' => [
                    'id' => $student->id,
                    'full_name' => trim(
                        "{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"
                    ),
                    'record_book_number' => $student->record_book_number,
                ],
                'curriculum' => [
                    'id' => $curriculum->id,
                    'course_number' => (int) $curriculum->course_number,
                    'semester_number' => (int) $curriculum->semester_number,
                    'discipline' => [
                        'id' => $curriculum->discipline->id,
                        'name' => $curriculum->discipline->name,
                        'code' => $curriculum->discipline->code,
                    ],
                    'group' => $curriculum->group ? [
                        'id' => $curriculum->group->id,
                        'name' => $curriculum->group->name,
                        'current_course' => $curriculum->group->current_course,
                    ] : null,
                ],
                'period' => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'status' => $period->status,
                ],
                'final_rating' => $finalValue,
                'is_admitted' => $isAdmitted,
                'modules' => $modulesData,
            ],
        ]);
    }
}
