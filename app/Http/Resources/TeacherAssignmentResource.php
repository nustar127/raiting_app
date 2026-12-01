<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'teacher_id' => $this->teacher_id,
            'curriculum_id' => $this->curriculum_id,
            'period_id' => $this->period_id,
            'teacher' => $this->whenLoaded('teacher', fn() => [
                'id' => $this->teacher->id,
                'full_name' => trim(
                    "{$this->teacher->user->last_name} {$this->teacher->user->first_name} {$this->teacher->user->middle_name}"
                ),
                'department_id' => $this->teacher->department_id,
            ]),
            'curriculum' => $this->whenLoaded('curriculum', fn() => [
                'id' => $this->curriculum->id,
                'course_number' => $this->curriculum->course_number,
                'semester_number' => $this->curriculum->semester_number,
                'modules_count' => $this->curriculum->modules_count ?? null,
                'discipline' => $this->curriculum->discipline ? [
                    'id' => $this->curriculum->discipline->id,
                    'name' => $this->curriculum->discipline->name,
                    'code' => $this->curriculum->discipline->code,
                    'department' => $this->curriculum->discipline->department ? [
                        'id' => $this->curriculum->discipline->department->id,
                        'short_name' => $this->curriculum->discipline->department->short_name,
                    ] : null,
                ] : null,
                'group' => $this->curriculum->group ? [
                    'id' => $this->curriculum->group->id,
                    'name' => $this->curriculum->group->name,
                    'current_course' => $this->curriculum->group->current_course,
                    'students_count' => $this->curriculum->group->students_count ?? null,
                ] : null,
            ]),
            'period' => $this->whenLoaded('period', fn() => [
                'id' => $this->period->id,
                'name' => $this->period->name,
                'academic_year' => $this->period->academic_year,
                'semester' => $this->period->semester,
                'status' => $this->period->status,
                'start_date' => $this->period->start_date?->toDateString(),
                'end_date' => $this->period->end_date?->toDateString(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
