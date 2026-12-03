<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'profile' => $this->buildProfile($user),
            'is_blocked' => $user->is_blocked,
            'must_change_password' => $user->must_change_password,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    private function buildProfile($user): ?array
    {
        $roleCode = $user->role?->code;

        if ($roleCode === 'student' && $user->student) {
            return [
                'type' => 'student',
                'student_id' => $user->student->id,
                'record_book_number' => $user->student->record_book_number,
                'status' => $user->student->status,
                'group' => $user->student->group ? [
                    'id' => $user->student->group->id,
                    'name' => $user->student->group->name,
                    'current_course' => $user->student->group->current_course,
                ] : null,
                'faculty' => $user->student->group?->faculty ? [
                    'id' => $user->student->group->faculty->id,
                    'name' => $user->student->group->faculty->name,
                    'short_name' => $user->student->group->faculty->short_name,
                ] : null,
                'faculty_id' => $user->student->group?->faculty_id,
            ];
        }

        if ($roleCode === 'teacher' && $user->teacher) {
            return [
                'type' => 'teacher',
                'teacher_id' => $user->teacher->id,
                'department' => $user->teacher->department ? [
                    'id' => $user->teacher->department->id,
                    'name' => $user->teacher->department->name,
                    'short_name' => $user->teacher->department->short_name,
                ] : null,
                'faculty_id' => $user->teacher->department?->faculty_id,
            ];
        }

        if ($roleCode === 'dean' && $user->deanEmployee) {
            return [
                'type' => 'dean',
                'dean_employee_id' => $user->deanEmployee->id,
                'faculty' => $user->deanEmployee->faculty ? [
                    'id' => $user->deanEmployee->faculty->id,
                    'name' => $user->deanEmployee->faculty->name,
                    'short_name' => $user->deanEmployee->faculty->short_name,
                ] : null,
                'faculty_id' => $user->deanEmployee->faculty_id,
            ];
        }

        if ($roleCode === 'admin') {
            return ['type' => 'admin'];
        }

        return null;
    }
}
