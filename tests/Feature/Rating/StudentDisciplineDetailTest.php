<?php

use App\Models\Curriculum;
use App\Models\Department;
use App\Models\Discipline;
use App\Models\Faculty;
use App\Models\FinalRating;
use App\Models\Grade;
use App\Models\GradeComment;
use App\Models\Group;
use App\Models\Module;
use App\Models\ModuleRating;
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

    $this->faculty = Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $this->dept = Department::create(['faculty_id' => $this->faculty->id, 'name' => 'ПИКС', 'short_name' => 'ПИКС']);
    $this->disc = Discipline::create(['department_id' => $this->dept->id, 'name' => 'РППБА', 'code' => 'РППБА']);
    $this->group = Group::create(['faculty_id' => $this->faculty->id, 'name' => '514371', 'enrollment_year' => 2023]);
    $this->curr = Curriculum::create([
        'discipline_id' => $this->disc->id,
        'group_id' => $this->group->id,
        'course_number' => 2,
        'semester_number' => 3,
    ]);
    $this->m1 = Module::create(['curriculum_id' => $this->curr->id, 'name' => 'Модуль 1', 'order_number' => 1]);
    $this->m2 = Module::create(['curriculum_id' => $this->curr->id, 'name' => 'Модуль 2', 'order_number' => 2]);

    $this->period = RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Осень 2025',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [1, 2, 3],
        'status' => 'closed',
    ]);

    $this->teacherUser = User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Иванов',
        'first_name' => 'Иван',
        'middle_name' => 'Иванович',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);
    $this->teacher = Teacher::create(['user_id' => $this->teacherUser->id, 'department_id' => $this->dept->id]);

    TeacherAssignment::create([
        'teacher_id' => $this->teacher->id,
        'curriculum_id' => $this->curr->id,
        'period_id' => $this->period->id,
    ]);

    // Веса
    WeightCoefficient::create([
        'period_id' => $this->period->id,
        'curriculum_id' => $this->curr->id,
        'level' => 'module',
        'module_id' => $this->m1->id,
        'weight_value' => 0.6,
    ]);
    WeightCoefficient::create([
        'period_id' => $this->period->id,
        'curriculum_id' => $this->curr->id,
        'level' => 'module',
        'module_id' => $this->m2->id,
        'weight_value' => 0.4,
    ]);

    $this->lab = WorkType::create(['name' => 'ЛР', 'code' => 'LAB']);
    $this->test = WorkType::create(['name' => 'Тест', 'code' => 'TST']);

    WeightCoefficient::create([
        'period_id' => $this->period->id,
        'curriculum_id' => $this->curr->id,
        'level' => 'work',
        'module_id' => $this->m1->id,
        'work_type_id' => $this->lab->id,
        'weight_value' => 0.6,
        'deadline_date' => '2025-10-20',
    ]);
    WeightCoefficient::create([
        'period_id' => $this->period->id,
        'curriculum_id' => $this->curr->id,
        'level' => 'work',
        'module_id' => $this->m1->id,
        'work_type_id' => $this->test->id,
        'weight_value' => 0.4,
        'deadline_date' => '2025-11-15',
    ]);

    // Студент
    $this->studentUser = User::create([
        'login' => 's1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Коростелёва',
        'first_name' => 'Юлия',
        'middle_name' => 'Александровна',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);
    $this->student = Student::create([
        'user_id' => $this->studentUser->id,
        'group_id' => $this->group->id,
        'record_book_number' => '100001',
        'status' => 'active',
    ]);

    $this->admin = User::create([
        'login' => 'admin',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Админ',
        'first_name' => 'А',
        'role_id' => Role::where('code', 'admin')->first()->id,
    ]);
});

it('GET /ratings/students/{id} содержит teacher_full_name, course_number, semester_number', function () {
    Grade::create([
        'student_id' => $this->student->id,
        'module_id' => $this->m1->id,
        'work_type_id' => $this->lab->id,
        'teacher_id' => $this->teacher->id,
        'period_id' => $this->period->id,
        'value' => 9,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);
    FinalRating::create([
        'student_id' => $this->student->id,
        'curriculum_id' => $this->curr->id,
        'period_id' => $this->period->id,
        'calculated_value' => 81.0,
        'is_admitted' => true,
        'calculated_at' => now(),
    ]);

    $response = $this->actingAs($this->admin, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}?period_id={$this->period->id}");

    $response->assertOk()
        ->assertJsonPath('data.student.group.id', $this->group->id)
        ->assertJsonPath('data.student.group.name', '514371')
        ->assertJsonPath('data.student.group.current_course', $this->group->current_course)
        ->assertJsonPath('data.disciplines.0.course_number', 2)
        ->assertJsonPath('data.disciplines.0.semester_number', 3)
        ->assertJsonPath('data.disciplines.0.teacher_full_name', 'Иванов Иван Иванович');
});

it('GET /ratings/students/{id}: студент без группы → 200, group = null', function () {
    // Студент без группы — не через API, а прямым update
    $this->student->update(['group_id' => null]);
    // Но group_id nullable? В миграции NOT NULL. Проверим через SQL.
    // Если NOT NULL — пропускаем этот тест через markTestSkipped.
})->skip('group_id NOT NULL в миграции — сценарий невозможен');

it('GET /ratings/students/{id}: 403 на чужую карточку', function () {
    $other = User::create([
        'login' => 'other',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Чужой',
        'first_name' => 'С',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}?period_id={$this->period->id}")
        ->assertStatus(403);
});

it('GET /periods для студента — только свой факультет', function () {
    // Период чужого факультета
    $otherFaculty = Faculty::create(['name' => 'ФРЭ', 'short_name' => 'ФРЭ']);
    RatingPeriod::create([
        'faculty_id' => $otherFaculty->id,
        'name' => 'Чужой',
        'academic_year' => 2025,
        'semester' => 2,
        'start_date' => '2026-02-01',
        'end_date' => '2026-06-30',
        'courses' => [1, 2],
        'status' => 'closed',
    ]);

    $response = $this->actingAs($this->studentUser, 'sanctum')
        ->getJson('/api/v1/periods');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.faculty_id', $this->faculty->id)
        ->assertJsonStructure([
            'data' => ['*' => ['id', 'name', 'start_date', 'status']],
        ]);
});

it('GET /ratings/students/{id}/disciplines/{curriculumId} — все работы включая без оценки', function () {
    // Оценка только за ЛР, тест без оценки
    Grade::create([
        'student_id' => $this->student->id,
        'module_id' => $this->m1->id,
        'work_type_id' => $this->lab->id,
        'teacher_id' => $this->teacher->id,
        'period_id' => $this->period->id,
        'value' => 9,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);
    ModuleRating::create([
        'student_id' => $this->student->id,
        'module_id' => $this->m1->id,
        'period_id' => $this->period->id,
        'calculated_value' => 81.0,
        'calculated_at' => now(),
    ]);

    $response = $this->actingAs($this->studentUser, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}/disciplines/{$this->curr->id}?period_id={$this->period->id}");

    $response->assertOk()
        ->assertJsonPath('data.curriculum.course_number', 2)
        ->assertJsonPath('data.curriculum.semester_number', 3)
        ->assertJsonPath('data.modules.0.weight_value', 0.6)
        ->assertJsonCount(2, 'data.modules.0.works');

    // Первая работа — ЛР с оценкой 9
    $labWork = collect($response->json('data.modules.0.works'))->firstWhere('work_type.code', 'LAB');
    expect($labWork['grade']['value'])->toBe(9);
    expect($labWork['weight_value'])->toBe(0.6);

    // Вторая — тест без оценки
    $testWork = collect($response->json('data.modules.0.works'))->firstWhere('work_type.code', 'TST');
    expect($testWork['grade'])->toBeNull();
    expect($testWork['weight_value'])->toBe(0.4);
});

it('module_rating = null для модуля без оценок', function () {
    $response = $this->actingAs($this->studentUser, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}/disciplines/{$this->curr->id}?period_id={$this->period->id}");

    $response->assertOk();
    $m1 = collect($response->json('data.modules'))->firstWhere('id', $this->m1->id);
    $m2 = collect($response->json('data.modules'))->firstWhere('id', $this->m2->id);

    expect($m1['module_rating'])->toBeNull();
    expect($m2['module_rating'])->toBeNull();
    expect($response->json('data.final_rating'))->toBeNull();
    expect($response->json('data.is_admitted'))->toBeFalse();
});

it('comments только для оценок этого студента', function () {
    $grade1 = Grade::create([
        'student_id' => $this->student->id,
        'module_id' => $this->m1->id,
        'work_type_id' => $this->lab->id,
        'teacher_id' => $this->teacher->id,
        'period_id' => $this->period->id,
        'value' => 9,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);
    GradeComment::create([
        'grade_id' => $grade1->id,
        'teacher_id' => $this->teacher->id,
        'comment_text' => 'Хорошая работа',
    ]);

    // Другой студент и его комментарий — не должен попасть
    $otherUser = User::create([
        'login' => 'other2',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Другой',
        'first_name' => 'С',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);
    $otherStudent = Student::create([
        'user_id' => $otherUser->id,
        'group_id' => $this->group->id,
        'record_book_number' => '100002',
        'status' => 'active',
    ]);
    $grade2 = Grade::create([
        'student_id' => $otherStudent->id,
        'module_id' => $this->m1->id,
        'work_type_id' => $this->lab->id,
        'teacher_id' => $this->teacher->id,
        'period_id' => $this->period->id,
        'value' => 7,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);
    GradeComment::create([
        'grade_id' => $grade2->id,
        'teacher_id' => $this->teacher->id,
        'comment_text' => 'Чужой комментарий',
    ]);

    $response = $this->actingAs($this->studentUser, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}/disciplines/{$this->curr->id}?period_id={$this->period->id}");

    $labWork = collect($response->json('data.modules.0.works'))->firstWhere('work_type.code', 'LAB');
    expect($labWork['comments'])->toHaveCount(1);
    expect($labWork['comments'][0]['comment_text'])->toBe('Хорошая работа');
    expect($labWork['comments'][0]['teacher']['full_name'])->toBe('Иванов Иван Иванович');
});

it('студент видит только свою детализацию — 403 на чужую', function () {
    $other = User::create([
        'login' => 'chujoy',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Чужой',
        'first_name' => 'С',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}/disciplines/{$this->curr->id}?period_id={$this->period->id}")
        ->assertStatus(403);
});

it('final_rating и is_admitted из FinalRating', function () {
    Grade::create([
        'student_id' => $this->student->id,
        'module_id' => $this->m1->id,
        'work_type_id' => $this->lab->id,
        'teacher_id' => $this->teacher->id,
        'period_id' => $this->period->id,
        'value' => 9,
        'date_assigned' => '2025-10-15',
        'weeks_late' => 0,
    ]);
    ModuleRating::create([
        'student_id' => $this->student->id,
        'module_id' => $this->m1->id,
        'period_id' => $this->period->id,
        'calculated_value' => 81.0,
        'calculated_at' => now(),
    ]);
    FinalRating::create([
        'student_id' => $this->student->id,
        'curriculum_id' => $this->curr->id,
        'period_id' => $this->period->id,
        'calculated_value' => 81.0,
        'is_admitted' => true,
        'calculated_at' => now(),
    ]);

    $response = $this->actingAs($this->studentUser, 'sanctum')
        ->getJson("/api/v1/ratings/students/{$this->student->id}/disciplines/{$this->curr->id}?period_id={$this->period->id}");

    $response->assertOk()
        ->assertJsonPath('data.final_rating', 81.0)
        ->assertJsonPath('data.is_admitted', true);
});
