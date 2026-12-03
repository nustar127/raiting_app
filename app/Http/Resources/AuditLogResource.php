<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $log = $this->resource;
        $user = $log->user;

        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'action' => $log->action,
            'action_label' => $log->action_label,
            'user' => $user ? [
                'id' => $user->id,
                'full_name' => trim("{$user->last_name} {$user->first_name} {$user->middle_name}"),
                'login' => $user->login,
                'role' => $user->role ? [
                    'code' => $user->role->code,
                    'name' => $user->role->name,
                ] : null,
            ] : null,
            'entity_type' => $log->entity_type,
            'entity_id' => $log->entity_id,
            'description' => $log->description,
            'ip_address' => $log->ip_address,
        ];
    }
}
