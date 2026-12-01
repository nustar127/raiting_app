<?php

use App\Models\Curriculum;
use App\Models\Department;
use App\Models\Discipline;
use App\Models\Faculty;
use App\Models\Grade;
use App\Models\Group;
use App\Models\Module;
use App\Models\RatingPeriod;
use App\Models\Role;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Models\WeightCoefficient;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(\Database\Seeders\RolesSeeder::class);
    $this->admin = User::create([
        'login' => 'admin_t',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'А',
        'first_name' => 'А',
        'role_id' => Role::where('code', 'admin')->first()->id,
    ]);
});

it('не удаляет кафедру с преподавателями', function () {
    $faculty = Faculty::create(['name' => 'Ф', 'short_name' => 'Ф']);
    $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'К', 'short_name' => 'К']);

    $tu = User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Т',
        'first_name' => 'Т',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);
    Teacher::create(['user_id' => $tu->id, 'department_id' => $dept->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/departments/{$dept->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить кафедру: за ней закреплены преподаватели.');
});

it('не удаляет кафедру с дисциплинами', function () {
    $faculty = Faculty::create(['name' => 'Ф', 'short_name' => 'Ф']);
    $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'К', 'short_name' => 'К']);
    Discipline::create(['department_id' => $dept->id, 'name' => 'Д', 'code' => 'Д']);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/departments/{$dept->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить кафедру: за ней закреплены дисциплины.');
});

it('не удаляет группу с учебным планом', function () {
    $faculty = Faculty::create(['name' => 'Ф', 'short_name' => 'Ф']);
    $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'К', 'short_name' => 'К']);
    $disc = Discipline::create(['department_id' => $dept->id, 'name' => 'Д', 'code' => 'Д']);
    $group = Group::create(['faculty_id' => $faculty->id, 'name' => 'G1', 'enrollment_year' => 2023]);
    Curriculum::create([
        'discipline_id' => $disc->id,
        'group_id' => $group->id,
        'course_number' => 2,
        'semester_number' => 3,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/groups/{$group->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить группу: для неё созданы учебные планы.');
});

it('не удаляет вид работы с весами', function () {
    $faculty = Faculty::create(['name' => 'Ф', 'short_name' => 'Ф']);
    $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'К', 'short_name' => 'К']);
    $disc = Discipline::create(['department_id' => $dept->id, 'name' => 'Д', 'code' => 'Д']);
    $group = Group::create(['faculty_id' => $faculty->id, 'name' => 'G1', 'enrollment_year' => 2023]);
    $curr = Curriculum::create(['discipline_id' => $disc->id, 'group_id' => $group->id, 'course_number' => 2, 'semester_number' => 3]);
    $mod = Module::create(['curriculum_id' => $curr->id, 'name' => 'М1', 'order_number' => 1]);
    $period = RatingPeriod::create([
        'faculty_id' => $faculty->id, 'name' => 'П', 'academic_year' => 2025, 'semester' => 1,
        'start_date' => '2025-09-01', 'end_date' => '2025-12-31', 'status' => 'open',
    ]);
    $wt = WorkType::create(['name' => 'ЛР', 'code' => 'LAB']);

    WeightCoefficient::create([
        'period_id' => $period->id, 'curriculum_id' => $curr->id,
        'level' => 'work', 'module_id' => $mod->id, 'work_type_id' => $wt->id, 'weight_value' => 1.0,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/work-types/{$wt->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить вид работы: он используется в весовых коэффициентах.');
});

it('не удаляет вид работы с оценками', function () {
    $faculty = Faculty::create(['name' => 'Ф', 'short_name' => 'Ф']);
    $dept = Department::create(['faculty_id' => $faculty->id, 'name' => 'К', 'short_name' => 'К']);
    $disc = Discipline::create(['department_id' => $dept->id, 'name' => 'Д', 'code' => 'Д']);
    $group = Group::create(['faculty_id' => $faculty->id, 'name' => 'G1', 'enrollment_year' => 2023]);
    $curr = Curriculum::create(['discipline_id' => $disc->id, 'group_id' => $group->id, 'course_number' => 2, 'semester_number' => 3]);
    $mod = Module::create(['curriculum_id' => $curr->id, 'name' => 'М1', 'order_number' => 1]);
    $period = RatingPeriod::create([
        'faculty_id' => $faculty->id, 'name' => 'П', 'academic_year' => 2025, 'semester' => 1,
        'start_date' => '2025-09-01', 'end_date' => '2025-12-31', 'status' => 'open',
    ]);
    $tu = User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Т',
        'first_name' => 'Т',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);
    $teacher = Teacher::create(['user_id' => $tu->id, 'department_id' => $dept->id]);
    $su = User::create([
        'login' => 's1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'С',
        'first_name' => 'С',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);
    $student = Student::create([
        'user_id' => $su->id, 'group_id' => $group->id,
        'record_book_number' => '100001', 'status' => 'active',
    ]);
    $wt = WorkType::create(['name' => 'ЛР', 'code' => 'LAB']);

    Grade::create([
        'student_id' => $student->id, 'module_id' => $mod->id, 'work_type_id' => $wt->id,
        'teacher_id' => $teacher->id, 'period_id' => $period->id,
        'value' => 9, 'date_assigned' => '2025-10-15', 'weeks_late' => 0,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/work-types/{$wt->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить вид работы: по нему уже выставлены оценки.');
});