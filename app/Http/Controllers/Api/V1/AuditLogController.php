<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Доступ только для администратора.'], 403);
        }

        $query = AuditLog::query()
            ->with(['user.role'])
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->select('audit_logs.*');

        // search по ФИО/логину
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('users.last_name', 'ilike', "%{$search}%")
                    ->orWhere('users.first_name', 'ilike', "%{$search}%")
                    ->orWhere('users.middle_name', 'ilike', "%{$search}%")
                    ->orWhere('users.login', 'ilike', "%{$search}%");
            });
        }

        if ($action = $request->query('action')) {
            $query->where('audit_logs.action', $action);
        }

        if ($dateFrom = $request->query('date_from')) {
            $query->whereDate('audit_logs.created_at', '>=', $dateFrom);
        }
        if ($dateTo = $request->query('date_to')) {
            $query->whereDate('audit_logs.created_at', '<=', $dateTo);
        }

        $sortBy = $request->query('sort_by', 'created_at');
        $sortDir = strtolower($request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        if ($sortBy === 'user') {
            $query->orderBy('users.last_name', $sortDir)
                ->orderBy('users.first_name', $sortDir);
        } elseif ($sortBy === 'action') {
            $query->orderBy('audit_logs.action', $sortDir);
        } else {
            $query->orderBy('audit_logs.created_at', $sortDir);
        }

        $perPage = max(1, min((int) $request->query('per_page', 25), 100));

        return AuditLogResource::collection($query->paginate($perPage));
    }

    public function actions(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) {
            return response()->json(['message' => 'Доступ только для администратора.'], 403);
        }

        $items = [];
        foreach (AuditLog::labels() as $code => $label) {
            $items[] = ['code' => $code, 'label' => $label];
        }

        return response()->json(['data' => $items]);
    }
}
