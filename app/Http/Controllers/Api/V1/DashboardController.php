<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Discipline;
use Illuminate\Database\Query\Builder as QueryBuilder;
use App\Http\Controllers\Controller;
use App\Http\Resources\FacultyDashboardResource;
use App\Http\Resources\GroupDashboardResource;
use App\Http\Resources\SummaryDashboardResource;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\RatingPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Доступ только для администратора.'], 403);
        }

        $academicYear = $request->query('academic_year');
        $semester = $request->query('semester');

        if (!$academicYear || !$semester) {
            $openPeriod = RatingPeriod::where('status', 'open')
                ->orderByDesc('academic_year')
                ->orderByDesc('semester')
                ->first();

            if (!$openPeriod) {
                return response()->json([
                    'message' => 'Нет открытого периода. Укажите academic_year и semester.',
                ], 404);
            }

            $academicYear = $openPeriod->academic_year;
            $semester = (int) $openPeriod->semester;
        } else {
            $academicYear = (int) $academicYear;
            $semester = (int) $semester;

            if (!in_array($semester, [1, 2], true)) {
                return response()->json(['message' => 'Семестр должен быть 1 или 2.'], 422);
            }
        }

        // Все факультеты вуза
        $faculties = Faculty::orderBy('name')->get();

        // Периоды факультетов за этот семестр
        $periodsByFaculty = RatingPeriod::where('academic_year', $academicYear)
            ->where('semester', $semester)
            ->get()
            ->keyBy('faculty_id');

        $periodIds = $periodsByFaculty->pluck('id')->all();

        // Группы по факультетам (одним запросом)
        $groupsByFaculty = DB::table('groups')
            ->selectRaw('faculty_id, COUNT(*) as cnt')
            ->groupBy('faculty_id')
            ->pluck('cnt', 'faculty_id')
            ->all();

        // Статистика по period_id
        $statsByPeriod = [];

        if (!empty($periodIds)) {
            // students_count + avg_rating по каждому period
            $rows = DB::table('cumulative_ratings as cr')
                ->join('students as s', 's.id', '=', 'cr.student_id')
                ->whereIn('cr.period_id', $periodIds)
                ->where('s.status', 'active')
                ->selectRaw('
                cr.period_id,
                COUNT(DISTINCT cr.student_id) as students_count,
                AVG(cr.calculated_value) as avg_rating
            ')
                ->groupBy('cr.period_id')
                ->get();

            foreach ($rows as $r) {
                $statsByPeriod[$r->period_id] = [
                    'students_count' => (int) $r->students_count,
                    'avg_rating' => $r->avg_rating !== null ? round((float) $r->avg_rating, 1) : null,
                    'not_admitted_count' => 0,
                ];
            }

            // not_admitted: студенты с is_admitted = false хотя бы по одной дисциплине
            $notAdmittedRows = DB::table('final_ratings as fr')
                ->whereIn('fr.period_id', $periodIds)
                ->where('fr.is_admitted', false)
                ->selectRaw('fr.period_id, COUNT(DISTINCT fr.student_id) as cnt')
                ->groupBy('fr.period_id')
                ->get();

            foreach ($notAdmittedRows as $r) {
                if (isset($statsByPeriod[$r->period_id])) {
                    $statsByPeriod[$r->period_id]['not_admitted_count'] = (int) $r->cnt;
                }
            }
        }

        // Глобальный avg — по всем студентам всех периодов (не среднее средних)
        $globalAvg = null;
        if (!empty($periodIds)) {
            $row = DB::table('cumulative_ratings as cr')
                ->join('students as s', 's.id', '=', 'cr.student_id')
                ->whereIn('cr.period_id', $periodIds)
                ->where('s.status', 'active')
                ->selectRaw('AVG(cr.calculated_value) as avg_rating')
                ->first();

            $globalAvg = $row && $row->avg_rating !== null ? round((float) $row->avg_rating, 1) : null;
        }

        // Сборка
        $facultiesData = [];
        $totals = [
            'faculties_count' => $faculties->count(),
            'groups_count' => 0,
            'students_count' => 0,
            'avg_rating' => $globalAvg,
            'admitted_count' => 0,
            'not_admitted_count' => 0,
        ];

        foreach ($faculties as $faculty) {
            $period = $periodsByFaculty->get($faculty->id);
            $groupCount = (int) ($groupsByFaculty[$faculty->id] ?? 0);
            $totals['groups_count'] += $groupCount;

            if ($period) {
                $stats = $statsByPeriod[$period->id] ?? null;
                $studentsCount = $stats['students_count'] ?? 0;
                $avgRating = $stats['avg_rating'] ?? null;
                $notAdmitted = $stats['not_admitted_count'] ?? 0;
                $admitted = max(0, $studentsCount - $notAdmitted);

                $totals['students_count'] += $studentsCount;
                $totals['admitted_count'] += $admitted;
                $totals['not_admitted_count'] += $notAdmitted;

                $facultiesData[] = [
                    'faculty_id' => $faculty->id,
                    'name' => $faculty->name,
                    'short_name' => $faculty->short_name,
                    'period' => ['id' => $period->id, 'status' => $period->status],
                    'groups_count' => $groupCount,
                    'students_count' => $studentsCount,
                    'avg_rating' => $avgRating,
                    'admitted_count' => $admitted,
                    'not_admitted_count' => $notAdmitted,
                ];
            } else {
                $facultiesData[] = [
                    'faculty_id' => $faculty->id,
                    'name' => $faculty->name,
                    'short_name' => $faculty->short_name,
                    'period' => null,
                    'groups_count' => $groupCount,
                    'students_count' => 0,
                    'avg_rating' => null,
                    'admitted_count' => 0,
                    'not_admitted_count' => 0,
                ];
            }
        }

        return response()->json([
            'data' => [
                'academic_year' => $academicYear,
                'semester' => $semester,
                'totals' => $totals,
                'faculties' => $facultiesData,
            ],
        ]);
    }


    private function ratingSource(
        int $facultyId,
        int $periodId,
        $course,
        $groupId,
        ?int $disciplineId,
    ): QueryBuilder {
        if ($disciplineId !== null) {
            $q = DB::table('final_ratings as fr')
                ->join('students as s', 's.id', '=', 'fr.student_id')
                ->join('groups as g', 'g.id', '=', 's.group_id')
                ->join('curricula as c', 'c.id', '=', 'fr.curriculum_id')
                ->where('fr.period_id', $periodId)
                ->where('g.faculty_id', $facultyId)
                ->where('s.status', 'active')
                ->where('c.discipline_id', $disciplineId);

            if ($course) {
                $q->where('g.enrollment_year', (int) date('Y') - (int) $course + 1);
            }
            if ($groupId) {
                $q->where('s.group_id', $groupId);
            }

            return $q->selectRaw('
            fr.student_id,
            s.group_id,
            fr.calculated_value,
            CASE WHEN fr.is_admitted THEN 0 ELSE 1 END AS has_debt
        ');
        }

        $q = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('cr.period_id', $periodId)
            ->where('g.faculty_id', $facultyId)
            ->where('s.status', 'active');

        if ($course) {
            $q->where('g.enrollment_year', (int) date('Y') - (int) $course + 1);
        }
        if ($groupId) {
            $q->where('s.group_id', $groupId);
        }

        return $q->selectRaw('
        cr.student_id,
        s.group_id,
        cr.calculated_value,
        CASE WHEN EXISTS (
            SELECT 1 FROM final_ratings fr
            WHERE fr.student_id = cr.student_id
              AND fr.period_id = cr.period_id
              AND fr.is_admitted = false
        ) THEN 1 ELSE 0 END AS has_debt
    ');
    }

    private function buildExtendedStats(int $facultyId, int $periodId, $course, $groupId, ?int $disciplineId): array
    {
        $source = $this->ratingSource($facultyId, $periodId, $course, $groupId, $disciplineId);

        $row = DB::query()->fromSub($source, 'src')->selectRaw('
        COUNT(DISTINCT src.student_id) AS students_count,
        COUNT(DISTINCT src.group_id) AS groups_count,
        AVG(src.calculated_value) AS avg_rating,
        MAX(src.calculated_value) AS max_rating,
        MIN(src.calculated_value) AS min_rating
    ')->first();

        $studentsCount = (int) ($row->students_count ?? 0);
        $groupsCount = (int) ($row->groups_count ?? 0);

        $admittedRow = DB::query()->fromSub($source, 'src')
            ->where('src.has_debt', 0)
            ->selectRaw('COUNT(DISTINCT src.student_id) AS cnt')
            ->first();
        $admitted = (int) ($admittedRow->cnt ?? 0);

        return [
            'avg_rating' => $row->avg_rating !== null ? round((float) $row->avg_rating, 1) : null,
            'students_count' => $studentsCount,
            'admitted_count' => $admitted,
            'not_admitted_count' => $studentsCount - $admitted,
            'groups_count' => $groupsCount,
            'max_rating' => $row->max_rating !== null ? round((float) $row->max_rating, 1) : null,
            'min_rating' => $row->min_rating !== null ? round((float) $row->min_rating, 1) : null,
        ];
    }

    private function buildDistribution(int $facultyId, int $periodId, $course, $groupId, ?int $disciplineId): array
    {
        $source = $this->ratingSource($facultyId, $periodId, $course, $groupId, $disciplineId);

        $rows = DB::query()->fromSub($source, 'src')
            ->selectRaw("
            CASE
                WHEN src.calculated_value < 54 THEN '0-53'
                WHEN src.calculated_value < 63 THEN '54-62'
                WHEN src.calculated_value < 72 THEN '63-71'
                WHEN src.calculated_value < 81 THEN '72-80'
                ELSE '81-90'
            END AS bucket,
            COUNT(*) AS cnt
        ")
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $result = [];
        foreach (['0-53', '54-62', '63-71', '72-80', '81-90'] as $b) {
            $result[$b] = (int) ($rows->get($b)->cnt ?? 0);
        }
        return $result;
    }

    private function buildDynamics(int $facultyId, $course, $groupId, ?int $disciplineId): array
    {
        $periods = RatingPeriod::where('faculty_id', $facultyId)
            ->orderBy('academic_year')
            ->orderBy('semester')
            ->get(['id', 'name']);

        $result = [];
        foreach ($periods as $p) {
            $source = $this->ratingSource($facultyId, $p->id, $course, $groupId, $disciplineId);
            $avg = DB::query()->fromSub($source, 'src')->avg('src.calculated_value');
            $result[] = [
                'period' => ['id' => $p->id, 'name' => $p->name],
                'avg_rating' => $avg !== null ? round((float) $avg, 1) : null,
            ];
        }
        return $result;
    }

    private function buildExtendedGroups(int $facultyId, int $periodId, $course, $groupId, ?int $disciplineId): array
    {
        $source = $this->ratingSource($facultyId, $periodId, $course, $groupId, $disciplineId);

        $rows = DB::query()->fromSub($source, 'src')
            ->selectRaw('
            src.group_id,
            COUNT(DISTINCT src.student_id) AS students_count,
            AVG(src.calculated_value) AS avg_rating
        ')
            ->groupBy('src.group_id')
            ->get();

        $groupNames = \App\Models\Group::whereIn('id', $rows->pluck('group_id')->all())
            ->pluck('name', 'id')
            ->all();

        $result = [];
        foreach ($rows as $r) {
            $result[] = [
                'group_id' => (int) $r->group_id,
                'group_name' => $groupNames[$r->group_id] ?? '',
                'students_count' => (int) $r->students_count,
                'avg_rating' => $r->avg_rating !== null ? round((float) $r->avg_rating, 1) : null,
            ];
        }

        usort($result, fn($a, $b) => strcmp($a['group_name'], $b['group_name']));
        return $result;
    }

    private function buildExtendedDisciplines(int $facultyId, int $periodId, $course, $groupId, ?int $disciplineId): array
    {
        if ($disciplineId !== null) {
            $source = $this->ratingSource($facultyId, $periodId, $course, $groupId, $disciplineId);
            $row = DB::query()->fromSub($source, 'src')
                ->selectRaw('COUNT(DISTINCT src.student_id) AS students_count, AVG(src.calculated_value) AS avg_rating')
                ->first();

            $disc = Discipline::find($disciplineId);
            if (!$disc) return [];

            return [[
                'discipline_id' => $disc->id,
                'discipline_name' => $disc->name,
                'avg_rating' => $row->avg_rating !== null ? round((float) $row->avg_rating, 1) : null,
                'students_count' => (int) ($row->students_count ?? 0),
            ]];
        }

        $q = DB::table('final_ratings as fr')
            ->join('students as s', 's.id', '=', 'fr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->join('curricula as c', 'c.id', '=', 'fr.curriculum_id')
            ->join('disciplines as d', 'd.id', '=', 'c.discipline_id')
            ->where('fr.period_id', $periodId)
            ->where('g.faculty_id', $facultyId)
            ->where('s.status', 'active');

        if ($course) {
            $q->where('g.enrollment_year', (int) date('Y') - (int) $course + 1);
        }
        if ($groupId) {
            $q->where('s.group_id', $groupId);
        }

        return $q->selectRaw('
            d.id AS discipline_id, d.name AS discipline_name,
            COUNT(DISTINCT fr.student_id) AS students_count,
            AVG(fr.calculated_value) AS avg_rating
        ')
            ->groupBy('d.id', 'd.name')
            ->orderBy('d.name')
            ->get()
            ->map(fn($r) => [
                'discipline_id' => (int) $r->discipline_id,
                'discipline_name' => $r->discipline_name,
                'avg_rating' => $r->avg_rating !== null ? round((float) $r->avg_rating, 1) : null,
                'students_count' => (int) $r->students_count,
            ])->all();
    }

    private function buildDebts(int $facultyId, int $periodId, $course, $groupId, ?int $disciplineId): array
    {
        $source = $this->ratingSource($facultyId, $periodId, $course, $groupId, $disciplineId);

        $row = DB::query()->fromSub($source, 'src')
            ->selectRaw('
            COUNT(DISTINCT src.student_id) AS total,
            COUNT(DISTINCT CASE WHEN src.has_debt = 1 THEN src.student_id END) AS with_debt
        ')
            ->first();

        $total = (int) ($row->total ?? 0);
        $withDebt = (int) ($row->with_debt ?? 0);

        return [
            'without_debt' => $total - $withDebt,
            'with_debt' => $withDebt,
        ];
    }
    /**
     * GET /dashboard/summary
     * Сводка: либо по факультету (декан), либо по вузу (админ).
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        $period = $this->resolvePeriod($request, $user);
        if (!$period) {
            return response()->json(['message' => 'Нет доступных периодов.'], 404);
        }

        // Декан видит только свой факультет
        $facultyScope = $request->attributes->get('faculty_scope');
        $facultyId = $facultyScope ?? $request->query('faculty_id');

        $data = $this->buildFacultyStats($period, $facultyId);

        return response()->json([
            'data' => new SummaryDashboardResource((object) [
                'period' => $period,
                'faculty_id' => $facultyId,
                'stats' => $data,
            ]),
        ]);
    }

    /**
     * GET /dashboard/faculty/{faculty}
     */
    public function faculty(Request $request, Faculty $faculty): JsonResponse
    {
        $user = $request->user();

        $facultyScope = $request->attributes->get('faculty_scope');
        if ($facultyScope !== null && (int) $facultyScope !== $faculty->id) {
            return response()->json(['message' => 'Доступ к другому факультету запрещён.'], 403);
        }

        $period = $this->resolvePeriod($request, $user, $faculty->id);
        if (!$period) {
            return response()->json(['message' => 'Нет доступных периодов.'], 404);
        }

        $course = $request->query('course');
        $groupId = $request->query('group_id');
        $disciplineId = $request->query('discipline_id') ? (int) $request->query('discipline_id') : null;

        $stats = $this->buildExtendedStats($faculty->id, $period->id, $course, $groupId, $disciplineId);
        $groups = $this->buildExtendedGroups($faculty->id, $period->id, $course, $groupId, $disciplineId);
        $distribution = $this->buildDistribution($faculty->id, $period->id, $course, $groupId, $disciplineId);
        $dynamics = $this->buildDynamics($faculty->id, $course, $groupId, $disciplineId);
        $disciplines = $this->buildExtendedDisciplines($faculty->id, $period->id, $course, $groupId, $disciplineId);
        $debts = $this->buildDebts($faculty->id, $period->id, $course, $groupId, $disciplineId);

        return response()->json([
            'data' => [
                'faculty' => [
                    'id' => $faculty->id,
                    'name' => $faculty->name,
                    'short_name' => $faculty->short_name,
                ],
                'period' => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'status' => $period->status,
                ],
                'stats' => $stats,
                'groups' => $groups,
                'distribution' => $distribution,
                'dynamics' => $dynamics,
                'disciplines' => $disciplines,
                'debts' => $debts,
            ],
        ]);
    }
    /**
     * GET /dashboard/group/{group}
     */
    public function group(Request $request, Group $group): JsonResponse
    {
        $user = $request->user();

        // Декан — только группы своего факультета
        $facultyScope = $request->attributes->get('faculty_scope');
        if ($facultyScope !== null && (int) $facultyScope !== $group->faculty_id) {
            return response()->json(['message' => 'Доступ к группе другого факультета запрещён.'], 403);
        }

        // Студент — только свою группу
        if ($user->isStudent() && $user->student?->group_id !== $group->id) {
            return response()->json(['message' => 'Доступ к чужой группе запрещён.'], 403);
        }

        $period = $this->resolvePeriod($request, $user, $group->faculty_id);
        if (!$period) {
            return response()->json(['message' => 'Нет доступных периодов.'], 404);
        }

        $stats = $this->buildGroupStats($period, $group->id);
        $disciplinesBreakdown = $this->buildGroupDisciplinesBreakdown($period, $group->id);
        $topStudents = $this->buildGroupTop($period, $group->id, 10);

        return response()->json([
            'data' => new GroupDashboardResource((object) [
                'group' => $group,
                'period' => $period,
                'stats' => $stats,
                'disciplines' => $disciplinesBreakdown,
                'top_students' => $topStudents,
            ]),
        ]);
    }

    // ---------------------------------------------------------------
    // Приватные методы
    // ---------------------------------------------------------------

    private function resolvePeriod(Request $request, $user, ?int $facultyId = null): ?RatingPeriod
    {
        if ($periodId = $request->query('period_id')) {
            return RatingPeriod::find($periodId);
        }

        if (!$facultyId) {
            if ($user->isDean() && $user->deanEmployee) {
                $facultyId = $user->deanEmployee->faculty_id;
            } elseif ($user->isStudent() && $user->student?->group) {
                $facultyId = $user->student->group->faculty_id;
            }
        }

        $q = RatingPeriod::query();
        if ($facultyId) {
            $q->where('faculty_id', $facultyId);
        }

        return $q->orderByDesc('academic_year')->orderByDesc('semester')->first();
    }

    /**
     * @return array{avg_rating: float, students_count: int, admitted_count: int, groups_count: int}
     */
    private function buildFacultyStats(RatingPeriod $period, ?int $facultyId): array
    {
        $query = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('cr.period_id', $period->id)
            ->where('s.status', 'active');

        if ($facultyId) {
            $query->where('g.faculty_id', $facultyId);
        }

        $row = $query->selectRaw('
            COUNT(DISTINCT cr.student_id) as students_count,
            AVG(cr.calculated_value) as avg_rating,
            COUNT(DISTINCT g.id) as groups_count
        ')->first();

        // admitted_count — сколько студентов имеют все is_admitted = true
        $admittedQuery = DB::table('final_ratings as fr')
            ->join('students as s', 's.id', '=', 'fr.student_id')
            ->join('groups as g', 'g.id', '=', 's.group_id')
            ->where('fr.period_id', $period->id)
            ->where('s.status', 'active')
            ->where('fr.is_admitted', false);

        if ($facultyId) {
            $admittedQuery->where('g.faculty_id', $facultyId);
        }

        $notAdmitted = $admittedQuery->distinct()->count('fr.student_id');
        $studentsCount = (int) ($row->students_count ?? 0);

        return [
            'avg_rating' => $row && $row->avg_rating !== null ? round((float) $row->avg_rating, 2) : 0.0,
            'students_count' => $studentsCount,
            'admitted_count' => max(0, $studentsCount - $notAdmitted),
            'not_admitted_count' => $notAdmitted,
            'groups_count' => (int) ($row->groups_count ?? 0),
        ];
    }

    /**
     * @return array<array{group_id: int, group_name: string, students_count: int, avg_rating: float}>
     */
    private function buildGroupsBreakdown(RatingPeriod $period, int $facultyId): array
    {
        // LEFT JOIN: все группы факультета, даже без студентов
        $rows = DB::table('groups as g')
            ->leftJoin('students as s', function ($join) {
                $join->on('s.group_id', '=', 'g.id')
                    ->where('s.status', 'active');
            })
            ->leftJoin('cumulative_ratings as cr', function ($join) use ($period) {
                $join->on('cr.student_id', '=', 's.id')
                    ->where('cr.period_id', '=', $period->id);
            })
            ->where('g.faculty_id', $facultyId)
            ->groupBy('g.id', 'g.name')
            ->selectRaw('
            g.id as group_id,
            g.name as group_name,
            COUNT(DISTINCT s.id) as students_count,
            AVG(cr.calculated_value) as avg_rating
        ')
            ->orderBy('g.name')
            ->get();

        return $rows->map(fn($r) => [
            'group_id' => (int) $r->group_id,
            'group_name' => $r->group_name,
            'students_count' => (int) $r->students_count,
            'avg_rating' => $r->avg_rating !== null ? round((float) $r->avg_rating, 2) : 0.0,
        ])->all();
    }

    /**
     * @return array{avg_rating: float, students_count: int, admitted_count: int, best_rating: float, worst_rating: float}
     */
    private function buildGroupStats(RatingPeriod $period, int $groupId): array
    {
        $row = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->where('cr.period_id', $period->id)
            ->where('s.group_id', $groupId)
            ->where('s.status', 'active')
            ->selectRaw('
                COUNT(cr.student_id) as students_count,
                AVG(cr.calculated_value) as avg_rating,
                MAX(cr.calculated_value) as best_rating,
                MIN(cr.calculated_value) as worst_rating
            ')
            ->first();

        $studentsCount = (int) ($row->students_count ?? 0);

        $notAdmitted = DB::table('final_ratings as fr')
            ->join('students as s', 's.id', '=', 'fr.student_id')
            ->where('fr.period_id', $period->id)
            ->where('s.group_id', $groupId)
            ->where('fr.is_admitted', false)
            ->distinct()
            ->count('fr.student_id');

        return [
            'avg_rating' => $row && $row->avg_rating !== null ? round((float) $row->avg_rating, 2) : 0.0,
            'students_count' => $studentsCount,
            'admitted_count' => max(0, $studentsCount - $notAdmitted),
            'not_admitted_count' => $notAdmitted,
            'best_rating' => $row && $row->best_rating !== null ? round((float) $row->best_rating, 2) : 0.0,
            'worst_rating' => $row && $row->worst_rating !== null ? round((float) $row->worst_rating, 2) : 0.0,
        ];
    }

    /**
     * @return array<array{discipline_id: int, discipline_name: string, avg_rating: float, students_count: int}>
     */
    private function buildGroupDisciplinesBreakdown(RatingPeriod $period, int $groupId): array
    {
        $rows = DB::table('final_ratings as fr')
            ->join('students as s', 's.id', '=', 'fr.student_id')
            ->join('curricula as c', 'c.id', '=', 'fr.curriculum_id')
            ->join('disciplines as d', 'd.id', '=', 'c.discipline_id')
            ->where('fr.period_id', $period->id)
            ->where('s.group_id', $groupId)
            ->where('s.status', 'active')
            ->groupBy('d.id', 'd.name')
            ->selectRaw('
                d.id as discipline_id,
                d.name as discipline_name,
                AVG(fr.calculated_value) as avg_rating,
                COUNT(DISTINCT fr.student_id) as students_count
            ')
            ->orderBy('d.name')
            ->get();

        return $rows->map(fn($r) => [
            'discipline_id' => (int) $r->discipline_id,
            'discipline_name' => $r->discipline_name,
            'avg_rating' => round((float) $r->avg_rating, 2),
            'students_count' => (int) $r->students_count,
        ])->all();
    }

    /**
     * @return array<array{rank: int, student_id: int, full_name: string, rating: float}>
     */
    private function buildGroupTop(RatingPeriod $period, int $groupId, int $limit): array
    {
        $rows = DB::table('cumulative_ratings as cr')
            ->join('students as s', 's.id', '=', 'cr.student_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('cr.period_id', $period->id)
            ->where('s.group_id', $groupId)
            ->where('s.status', 'active')
            ->orderByDesc('cr.calculated_value')
            ->limit($limit)
            ->selectRaw('
                s.id as student_id,
                u.last_name,
                u.first_name,
                u.middle_name,
                cr.calculated_value as rating
            ')
            ->get();

        return $rows->values()->map(fn($r, $idx) => [
            'rank' => $idx + 1,
            'student_id' => (int) $r->student_id,
            'full_name' => trim("{$r->last_name} {$r->first_name} {$r->middle_name}"),
            'rating' => round((float) $r->rating, 2),
        ])->all();
    }
}
