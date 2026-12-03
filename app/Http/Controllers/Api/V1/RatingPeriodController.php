<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RatingPeriod\StoreRatingPeriodRequest;
use App\Http\Requests\RatingPeriod\UpdateRatingPeriodRequest;
use App\Http\Resources\RatingPeriodResource;
use App\Models\RatingPeriod;
use App\Services\Rating\PeriodService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use App\Services\Rating\WeightService;
use App\Services\Audit\AuditLogger;

class RatingPeriodController extends Controller
{
    public function __construct(
        private readonly PeriodService $periodService,
        private readonly WeightService $weightService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function approveWeights(Request $request, RatingPeriod $period): JsonResponse
    {
        // Только декан своего факультета или админ
        $user = $request->user();
        $allowed = $user->isAdmin()
            || ($user->isDean() && $user->deanEmployee?->faculty_id === $period->faculty_id);

        if (!$allowed) {
            return response()->json(['message' => 'Недостаточно прав.'], 403);
        }

        if ($period->isClosed()) {
            return response()->json(['message' => 'Период закрыт — утверждать веса нельзя.'], 409);
        }

        try {
            $this->weightService->approveAll($period, $user->id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Не удалось утвердить веса.',
                'errors' => $e->errors(),
            ], 422);
        }

        $this->auditLogger->log(
            'weight.approved',
            entity: $period,
            description: "Утверждены веса периода: {$period->name}",
        );

        return response()->json(['message' => 'Веса утверждены.']);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', RatingPeriod::class);

        $query = RatingPeriod::query()->with('faculty');

        // Scoping для декана
        if ($facultyScope = $request->attributes->get('faculty_scope')) {
            $query->where('faculty_id', $facultyScope);
        }

        $user = $request->user();

        if ($user->isStudent()) {
            if ($user->student?->group) {
                $query->where('faculty_id', $user->student->group->faculty_id);
            } else {
                $query->whereRaw('1 = 0'); // студент без группы видит пустой список
            }
        }

        if ($facultyId = $request->query('faculty_id')) {
            $query->where('faculty_id', $facultyId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($year = $request->query('academic_year')) {
            $query->where('academic_year', $year);
        }

        if ($semester = $request->query('semester')) {
            $query->where('semester', $semester);
        }

        $query->orderByDesc('academic_year')->orderByDesc('semester');

        $perPage = max(1, min((int) $request->query('per_page', 20), 500));

        return RatingPeriodResource::collection($query->paginate($perPage));
    }

    public function store(StoreRatingPeriodRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // Проверка пересечения — только если не force
        if (!$request->boolean('force')) {
            $overlap = $this->findOverlap(
                (int) $validated['faculty_id'],
                $validated['start_date'],
                $validated['end_date'],
                $validated['courses']
            );

            if ($overlap) {
                return response()->json([
                    'message' => "Период с такими датами и курсами уже существует: «{$overlap->name}». Всё равно создать?",
                    'code' => 'period_overlap',
                ], 409);
            }
        }

        $period = RatingPeriod::create([
            'faculty_id' => $validated['faculty_id'],
            'name' => $validated['name'],
            'academic_year' => $validated['academic_year'],
            'semester' => $validated['semester'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'courses' => $validated['courses'],
            'status' => RatingPeriod::STATUS_CLOSED,
        ]);

        return (new RatingPeriodResource($period->fresh()->load('faculty')))
            ->response()
            ->setStatusCode(201);
    }

    private function findOverlap(int $facultyId, string $start, string $end, array $courses): ?RatingPeriod
    {
        $candidates = RatingPeriod::where('faculty_id', $facultyId)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('start_date', [$start, $end])
                    ->orWhereBetween('end_date', [$start, $end])
                    ->orWhere(function ($q) use ($start, $end) {
                        $q->where('start_date', '<=', $start)
                            ->where('end_date', '>=', $end);
                    });
            })
            ->get();

        foreach ($candidates as $period) {
            $periodCourses = $period->courses ?? [];
            if (!empty(array_intersect($courses, $periodCourses))) {
                return $period;
            }
        }

        return null;
    }

    public function show(RatingPeriod $period): RatingPeriodResource
    {
        Gate::authorize('view', $period);

        $period->load('faculty');

        return new RatingPeriodResource($period);
    }

    public function update(UpdateRatingPeriodRequest $request, RatingPeriod $period): RatingPeriodResource|JsonResponse
    {
        Gate::authorize('update', $period);

        if ($period->isOpen()) {
            return response()->json([
                'message' => 'Нельзя изменить открытый период.',
            ], 409);
        }

        $period->update($request->validated());

        return new RatingPeriodResource($period->fresh()->load('faculty'));
    }

    public function destroy(RatingPeriod $period): JsonResponse
    {
        Gate::authorize('delete', $period);

        $period->delete();

        return response()->json(null, 204);
    }

    public function open(RatingPeriod $period): RatingPeriodResource|JsonResponse
    {
        Gate::authorize('open', $period);

        try {
            $this->periodService->open($period);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Не удалось открыть период.',
                'errors' => $e->errors(),
            ], 422);
        }

        $this->auditLogger->log(
            'period.opened',
            entity: $period,
            description: "Открыт период: {$period->name}",
        );

        return new RatingPeriodResource($period->fresh()->load('faculty'));
    }

    public function close(RatingPeriod $period): RatingPeriodResource|JsonResponse
    {
        Gate::authorize('close', $period);

        try {
            $this->periodService->close($period);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Не удалось закрыть период.',
                'errors' => $e->errors(),
            ], 422);
        }

        $this->auditLogger->log(
            'period.closed',
            entity: $period,
            description: "Закрыт период: {$period->name}",
        );

        return new RatingPeriodResource($period->fresh()->load('faculty'));
    }

    public function weightsSummary(Request $request, RatingPeriod $period): JsonResponse
    {
        // Только декан своего факультета или админ
        $user = $request->user();
        $allowed = $user->isAdmin()
            || ($user->isDean() && $user->deanEmployee?->faculty_id === $period->faculty_id);

        if (!$allowed) {
            return response()->json(['message' => 'Недостаточно прав.'], 403);
        }

        $summary = app(\App\Services\Rating\WeightService::class)->getSummary($period);

        return response()->json([
            'data' => [
                'period' => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'academic_year' => $period->academic_year,
                    'semester' => $period->semester,
                    'status' => $period->status,
                ],
                'curricula' => $summary,
            ],
        ]);
    }
}
