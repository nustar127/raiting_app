<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentRatingCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $student = $this->student;

        return [
            'student' => [
                'id' => $student->id,
                'full_name' => trim(
                    "{$student->user->last_name} {$student->user->first_name} {$student->user->middle_name}"
                ),
                'record_book_number' => $student->record_book_number,
                'group' => $student->group ? [
                    'id' => $student->group->id,
                    'name' => $student->group->name,
                    'current_course' => $student->group->current_course,
                ] : null,
            ],
            'period' => [
                'id' => $this->period->id,
                'name' => $this->period->name,
                'academic_year' => $this->period->academic_year,
                'semester' => $this->period->semester,
                'status' => $this->period->status,
            ],
            'cumulative_rating' => $this->cumulative
                ? (float) $this->cumulative->calculated_value
                : null,
            'disciplines_count' => $this->cumulative?->disciplines_count ?? 0,
            'is_admitted_anywhere' => $this->finals->every(fn($f) => $f->is_admitted),
            'places' => $this->places,
            'disciplines' => $this->finals->map(function ($f) {
                $assignment = $this->assignments->get($f->curriculum_id);
                $teacher = $assignment?->teacher;

                return [
                    'curriculum_id' => $f->curriculum_id,
                    'discipline_name' => $f->curriculum->discipline->name,
                    'discipline_code' => $f->curriculum->discipline->code,
                    'course_number' => (int) $f->curriculum->course_number,
                    'semester_number' => (int) $f->curriculum->semester_number,
                    'teacher_full_name' => $teacher
                        ? trim("{$teacher->user->last_name} {$teacher->user->first_name} {$teacher->user->middle_name}")
                        : null,
                    'final_rating' => (float) $f->calculated_value,
                    'is_admitted' => (bool) $f->is_admitted,
                ];
            })->values(),
            'modules' => $this->modules->map(fn($mr) => [
                'module_id' => $mr->module_id,
                'module_name' => $mr->module->name,
                'order_number' => $mr->module->order_number,
                'module_rating' => (float) $mr->calculated_value,
            ])->values(),
        ];
    }
}
