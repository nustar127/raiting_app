<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
{
    $user = $request->user();

    if (!$user || !$user->must_change_password) {
        return $next($request);
    }

    // Разрешаем auth-роуты и все GET-запросы (чтение)
    $allowedPaths = [
        'api/v1/auth/change-password',
        'api/v1/auth/logout',
        'api/v1/auth/me',
        // на всякий случай, если путь без api/
        'v1/auth/change-password',
        'v1/auth/logout',
        'v1/auth/me',
    ];

    if (in_array($request->path(), $allowedPaths, true)) {
        return $next($request);
    }

    // GET-запросы (чтение) разрешены — блокируем только изменение
    if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
        return $next($request);
    }

    return response()->json([
        'message' => 'Требуется смена временного пароля.',
        'code' => 'password_change_required',
    ], 423);
}
}
