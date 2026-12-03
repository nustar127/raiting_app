<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TeacherAssignment\StoreTeacherAssignmentRequest;
use App\Http\Resources\TeacherAssignmentResource;
use App\Models\TeacherAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TeacherAssignmentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', TeacherAssignment::class);

        $query = TeacherAssignment::query()
            ->with([
                'teacher.user',
                'curriculum.discipline.department',
                'curriculum.group' => fn($q) => $q->withCount('students'),
                'curriculum' => fn($q) => $q->withCount('modules'),
                'period',
            ])
            ->join('rating_periods', 'rating_periods.id', '=', 'teacher_assignments.period_id')
            ->join('curricula', 'curricula.id', '=', 'teacher_assignments.curriculum_id')
            ->join('disciplines', 'disciplines.id', '=', 'curricula.discipline_id')
            ->select('teacher_assignments.*');

        if ($facultyScope = $request->attributes->get('faculty_scope')) {
            $query->whereHas('curriculum.group', fn($q) => $q->where('faculty_id', $facultyScope));
        }
        if ($teacherScope = $request->attributes->get('teacher_scope')) {
            $query->where('teacher_id', $teacherScope);
        }

        if ($teacherId = $request->query('teacher_id')) {
            $query->where('teacher_id', $teacherId);
        }
        if ($curriculumId = $request->query('curriculum_id')) {
            $query->where('curriculum_id', $curriculumId);
        }
        if ($periodId = $request->query('period_id')) {
            $query->where('period_id', $periodId);
        }
        if ($periodStatus = $request->query('period_status')) {
            $query->where('rating_periods.status', $periodStatus);
        }

        $query->orderByRaw("CASE WHEN rating_periods.status = 'open' THEN 0 ELSE 1 END ASC")
            ->orderBy('disciplines.name', 'asc');

        $perPage = max(1, min((int) $request->query('per_page', 20), 100));

        return TeacherAssignmentResource::collection($query->paginate($perPage));
    }

    public function store(StoreTeacherAssignmentRequest $request): JsonResponse
    {
        Gate::authorize('create', TeacherAssignment::class);

        $assignment = TeacherAssignment::create($request->validated());

        return (new TeacherAssignmentResource(
            $assignment->load(['teacher.user', 'curriculum', 'period'])
        ))->response()->setStatusCode(201);
    }

    public function show(TeacherAssignment $teacherAssignment): TeacherAssignmentResource
    {
        Gate::authorize('view', $teacherAssignment);

        $teacherAssignment->load([
            'teacher.user',
            'curriculum.discipline.department',
            'curriculum.group' => fn($q) => $q->withCount('students'),
            'curriculum' => fn($q) => $q->withCount('modules'),
            'period',
        ]);

        return new TeacherAssignmentResource($teacherAssignment);
    }

    public function destroy(TeacherAssignment $teacherAssignment): JsonResponse
    {
        Gate::authorize('delete', $teacherAssignment);

        // Проверяем, есть ли оценки от этого преподавателя по модулям этого curriculum в этом периоде
        $moduleIds = $teacherAssignment->curriculum->modules()->pluck('id');

        $hasGrades = \App\Models\Grade::where('teacher_id', $teacherAssignment->teacher_id)
            ->where('period_id', $teacherAssignment->period_id)
            ->whereIn('module_id', $moduleIds)
            ->exists();

        if ($hasGrades) {
            return response()->json([
                'message' => 'Невозможно удалить привязку: по этой дисциплине уже выставлены оценки.',
            ], 409);
        }

        $teacherAssignment->delete();

        return response()->json(null, 204);
    }
}
