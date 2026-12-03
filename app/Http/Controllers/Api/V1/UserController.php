<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Resources\UserListItemResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Services\Audit\AuditLogger;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}
    /**
     * GET /users
     * Единый список учётных записей. Только admin.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()
            ->with([
                'role',
                'student.group',
                'teacher.department',
                'deanEmployee.faculty',
            ])
            ->join('roles', 'roles.id', '=', 'users.role_id')
            ->select('users.*');

        // Поиск по ФИО и логину
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('users.last_name', 'ilike', "%{$search}%")
                    ->orWhere('users.first_name', 'ilike', "%{$search}%")
                    ->orWhere('users.middle_name', 'ilike', "%{$search}%")
                    ->orWhere('users.login', 'ilike', "%{$search}%");
            });
        }

        // Фильтр по роли
        if ($role = $request->query('role')) {
            $query->where('roles.code', $role);
        }

        // Фильтр по блокировке
        if ($request->has('is_blocked') && $request->query('is_blocked') !== '') {
            $query->where('users.is_blocked', (bool) $request->query('is_blocked'));
        }

        // Сортировка
        $sortBy = $request->query('sort_by', 'full_name');
        $sortDir = strtolower($request->query('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        match ($sortBy) {
            'login' => $query->orderBy('users.login', $sortDir),
            'role' => $query->orderBy('roles.code', $sortDir),
            'is_blocked' => $query->orderBy('users.is_blocked', $sortDir),
            'created_at' => $query->orderBy('users.created_at', $sortDir),
            default => $query->orderBy('users.last_name', $sortDir)
                ->orderBy('users.first_name', $sortDir)
                ->orderBy('users.middle_name', $sortDir),
        };

        $perPage = max(1, min((int) $request->query('per_page', 20), 100));

        return UserListItemResource::collection($query->paginate($perPage));
    }

    /**
     * POST /users
     * Создание учётной записи администратора. Только admin.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $login = $validated['login'] ?? $this->generateAdminLogin();
        $password = Str::random(12);

        $adminRole = Role::where('code', 'admin')->firstOrFail();

        $user = DB::transaction(function () use ($validated, $login, $password, $adminRole) {
            return User::create([
                'login' => $login,
                'password_hash' => Hash::make($password),
                'last_name' => $validated['last_name'],
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'role_id' => $adminRole->id,
                'is_blocked' => false,
                'must_change_password' => true,
            ]);
        });

        $user->load('role');

        $this->auditLogger->log(
            'user.created',
            entity: $user,
            description: "Создан администратор: {$user->login}",
        );

        return response()->json([
            'data' => new UserListItemResource($user),
            'credentials' => [
                'login' => $login,
                'temporary_password' => $password,
            ],
        ], 201);
    }

    /**
     * POST /users/{user}/block
     */
    public function block(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Нельзя заблокировать собственную учётную запись.',
            ], 409);
        }

        if ($user->is_blocked) {
            return response()->json([
                'message' => 'Учётная запись уже заблокирована.',
            ], 422);
        }

        DB::transaction(function () use ($user) {
            $user->update(['is_blocked' => true]);
            // Отзываем все токены — пользователь вылетает сразу
            $user->tokens()->delete();
        });

        $this->auditLogger->log(
            'user.blocked',
            entity: $user,
            description: "Заблокирован: {$user->login}",
        );

        return response()->json([
            'data' => new UserListItemResource($this->reloadUser($user)),
        ]);
    }

    /**
     * POST /users/{user}/unblock
     */
    public function unblock(Request $request, User $user): JsonResponse
    {
        if (!$user->is_blocked) {
            return response()->json([
                'message' => 'Учётная запись не заблокирована.',
            ], 422);
        }

        $user->update(['is_blocked' => false]);

        $this->auditLogger->log(
            'user.unblocked',
            entity: $user,
            description: "Разблокирован: {$user->login}",
        );

        return response()->json([
            'data' => new UserListItemResource($this->reloadUser($user)),
        ]);
    }

    /**
     * POST /users/{user}/reset-password
     */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Для смены собственного пароля используйте раздел «Смена пароля».',
            ], 409);
        }

        $password = Str::random(12);

        DB::transaction(function () use ($user, $password) {
            $user->update([
                'password_hash' => Hash::make($password),
                'must_change_password' => true,
            ]);
            // Отзываем все токены — пользователь должен перелогиниться
            $user->tokens()->delete();
        });

        $this->auditLogger->log(
            'user.password_reset',
            entity: $user,
            description: "Сброшен пароль: {$user->login}",
        );

        return response()->json([
            'message' => 'Пароль сброшен.',
            'credentials' => [
                'login' => $user->login,
                'temporary_password' => $password,
            ],
        ]);
    }

    // ---------------------------------------------------------------
    // Приватные
    // ---------------------------------------------------------------

    private function generateAdminLogin(): string
    {
        $base = 'admin';
        $login = $base;
        $i = 1;

        while (User::where('login', $login)->exists()) {
            $login = $base . '_' . $i;
            $i++;
        }

        return $login;
    }

    private function reloadUser(User $user): User
    {
        return $user->fresh()->load([
            'role',
            'student.group',
            'teacher.department',
            'deanEmployee.faculty',
        ]);
    }
}
