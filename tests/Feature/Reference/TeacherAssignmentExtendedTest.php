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
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(\Database\Seeders\RolesSeeder::class);
    $this->admin = User::create([
        'login' => 'admin',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'А',
        'first_name' => 'А',
        'role_id' => Role::where('code', 'admin')->first()->id,
    ]);
});

function setupAssignContext(string $periodStatus = 'open'): array
{
    $f = Faculty::create(['name' => 'Ф', 'short_name' => 'Ф']);
    $d = Department::create(['faculty_id' => $f->id, 'name' => 'К', 'short_name' => 'ПИКС']);
    $disc = Discipline::create(['department_id' => $d->id, 'name' => 'РППБА', 'code' => 'РППБА_' . uniqid(),]);
    $g = Group::create(['faculty_id' => $f->id, 'name' => '514371', 'enrollment_year' => 2023]);
    $curr = Curriculum::create(['discipline_id' => $disc->id, 'group_id' => $g->id, 'course_number' => 2, 'semester_number' => 3]);
    $m1 = Module::create(['curriculum_id' => $curr->id, 'name' => 'М1', 'order_number' => 1]);
    $m2 = Module::create(['curriculum_id' => $curr->id, 'name' => 'М2', 'order_number' => 2]);

    $tu = User::create([
        'login' => 't_' . uniqid(),
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Иванов',
        'first_name' => 'Иван',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);
    $t = Teacher::create(['user_id' => $tu->id, 'department_id' => $d->id]);

    $p = RatingPeriod::create([
        'faculty_id' => $f->id,
        'name' => 'П',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'status' => $periodStatus,
    ]);
    $ta = TeacherAssignment::create(['teacher_id' => $t->id, 'curriculum_id' => $curr->id, 'period_id' => $p->id]);

    // Студент
    $su = User::create([
        'login' => 's_' . uniqid(),
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'С',
        'first_name' => 'С',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);
    $s = Student::create([
        'user_id' => $su->id,
        'group_id' => $g->id,
        'record_book_number' => '100001',
        'status' => 'active',
    ]);

    $wt = WorkType::create(['name' => 'ЛР', 'code' => 'LAB']);

    return compact('f', 'd', 'disc', 'g', 'curr', 'm1', 'm2', 't', 'tu', 'p', 'ta', 's', 'wt');
}

it('teacher-assignments возвращает расширенные вложенные объекты', function () {
    $ctx = setupAssignContext();

    $response = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/teacher-assignments?period_id={$ctx['p']->id}");

    $response->assertOk()
        ->assertJsonPath('data.0.curriculum.discipline.name', 'РППБА')
        ->assertJsonPath('data.0.curriculum.discipline.code', 'РППБА')
        ->assertJsonPath('data.0.curriculum.discipline.department.short_name', 'ПИКС')
        ->assertJsonPath('data.0.curriculum.group.name', '514371')
        ->assertJsonPath('data.0.curriculum.group.students_count', 1)
        ->assertJsonPath('data.0.curriculum.modules_count', 2)
        ->assertJsonPath('data.0.period.status', 'open')
        ->assertJsonPath('data.0.period.start_date', '2025-09-01');
});

it('teacher-assignments фильтрует по period_status', function () {
    $open = setupAssignContext('open');
    $closed = setupAssignContext('closed');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/teacher-assignments?period_status=open')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/teacher-assignments?period_status=closed')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('modules возвращает discipline и group внутри curriculum', function () {
    $ctx = setupAssignContext();

    $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/modules?curriculum_id={$ctx['curr']->id}")
        ->assertOk()
        ->assertJsonPath('data.0.curriculum.discipline.name', 'РППБА')
        ->assertJsonPath('data.0.curriculum.discipline.code', 'РППБА')
        ->assertJsonPath('data.0.curriculum.group.name', '514371');
});

it('BR-02: пятый модуль — 422 с ошибкой на curriculum_id', function () {
    $ctx = setupAssignContext();

    Module::create(['curriculum_id' => $ctx['curr']->id, 'name' => 'М3', 'order_number' => 3]);
    Module::create(['curriculum_id' => $ctx['curr']->id, 'name' => 'М4', 'order_number' => 4]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/modules', [
            'curriculum_id' => $ctx['curr']->id,
            'name' => 'М5',
            'order_number' => 5,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['curriculum_id'])
        ->assertJsonPath('errors.curriculum_id.0', 'В учебном плане не может быть больше 4 модулей.');
});

it('не удаляет curriculum с привязками преподавателей', function () {
    $ctx = setupAssignContext();

    // Убираем модули, чтобы не блокировало по modules
    $ctx['m1']->delete();
    $ctx['m2']->delete();

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/curricula/{$ctx['curr']->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить запись учебного плана: к ней привязаны преподаватели.');
});

it('не удаляет модуль с оценками', function () {
    $ctx = setupAssignContext();
    Grade::create([
        'student_id' => $ctx['s']->id,
        'module_id' => $ctx['m1']->id,
        'work_type_id' => $ctx['wt']->id,
        'teacher_id' => $ctx['t']->id,
        'period_id' => $ctx['p']->id,
        'value' => 9,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/modules/{$ctx['m1']->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить модуль: по нему уже выставлены оценки.');
});

it('не удаляет teacher-assignment с выставленными оценками', function () {
    $ctx = setupAssignContext();
    Grade::create([
        'student_id' => $ctx['s']->id,
        'module_id' => $ctx['m1']->id,
        'work_type_id' => $ctx['wt']->id,
        'teacher_id' => $ctx['t']->id,
        'period_id' => $ctx['p']->id,
        'value' => 9,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->deleteJson("/api/v1/teacher-assignments/{$ctx['ta']->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Невозможно удалить привязку: по этой дисциплине уже выставлены оценки.');
});

it('curricula per_page=100 работает', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/curricula?per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});

it('teachers per_page=100 работает', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/teachers?per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});

it('periods per_page=100 работает', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/periods?per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});
