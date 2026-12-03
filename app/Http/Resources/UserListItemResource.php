<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserListItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->id,
            'login' => $user->login,
            'last_name' => $user->last_name,
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'full_name' => trim("{$user->last_name} {$user->first_name} {$user->middle_name}"),
            'role' => [
                'code' => $user->role?->code,
                'name' => $user->role?->name,
            ],
            'is_blocked' => (bool) $user->is_blocked,
            'must_change_password' => (bool) $user->must_change_password,
            'subtitle' => $this->buildSubtitle($user),
            'profile_id' => $this->buildProfileId($user),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    private function buildSubtitle($user): ?string
    {
        $roleCode = $user->role?->code;

        if ($roleCode === 'student' && $user->student) {
            if ($user->student->status !== 'active') {
                return match ($user->student->status) {
                    'expelled' => 'Отчислен',
                    'academic_leave' => 'Академический отпуск',
                    default => null,
                };
            }
            return $user->student->group
                ? "Группа {$user->student->group->name}"
                : null;
        }

        if ($roleCode === 'teacher' && $user->teacher?->department) {
            return "Кафедра {$user->teacher->department->short_name}";
        }

        if ($roleCode === 'dean' && $user->deanEmployee?->faculty) {
            return "Факультет {$user->deanEmployee->faculty->short_name}";
        }

        return null;
    }

    private function buildProfileId($user): ?int
    {
        return match ($user->role?->code) {
            'student' => $user->student?->id,
            'teacher' => $user->teacher?->id,
            'dean' => $user->deanEmployee?->id,
            default => null,
        };
    }
}
