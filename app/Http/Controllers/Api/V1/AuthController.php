<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Audit\AuditLogger;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly AuditLogger $auditLogger,
    ) {}

    private function loadAuthRelations(User $user): User
    {
        return $user->load([
            'role',
            'student.group.faculty',
            'teacher.department',
            'deanEmployee.faculty',
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $login = $request->validated('login');

        try {
            $user = $this->authService->attempt($login, $request->validated('password'));
        } catch (\Illuminate\Validation\ValidationException $e) {
            // login_failed — пытаемся найти существующего пользователя
            $existing = \App\Models\User::where('login', $login)->first();
            $this->auditLogger->log(
                action: 'auth.login_failed',
                entity: $existing,
                description: "Неудачная попытка входа: {$login}",
                userId: $existing?->id,
            );
            throw $e;
        }

        $token = $user->createToken('api')->plainTextToken;
        $user = $this->loadAuthRelations($user);

        $this->auditLogger->log(
            action: 'auth.login',
            entity: $user,
            description: "Вход в систему: {$user->login}",
            userId: $user->id,
        );

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
            'must_change_password' => $user->must_change_password,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->auditLogger->log(
            action: 'auth.logout',
            entity: $user,
            description: "Выход из системы: {$user->login}",
            userId: $user->id,
        );

        $user->currentAccessToken()?->delete();

        return response()->json(['message' => 'Выход выполнен.']);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $this->authService->changePassword($user, $request->validated('current_password'), $request->validated('new_password'));

        $this->auditLogger->log(
            action: 'auth.password_changed',
            entity: $user,
            description: "Смена пароля: {$user->login}",
            userId: $user->id,
        );

        return response()->json(['message' => 'Пароль изменён. Выполните повторный вход.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->loadAuthRelations($request->user());

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }
}
