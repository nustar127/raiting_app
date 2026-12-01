<?php

use App\Models\DeanEmployee;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Role;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(\Database\Seeders\RolesSeeder::class);

    $this->admin = User::create([
        'login' => 'admin_root',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Админ',
        'first_name' => 'Главный',
        'role_id' => Role::where('code', 'admin')->first()->id,
    ]);
});

it('admin видит список пользователей', function () {
    User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Иванов',
        'first_name' => 'Иван',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('не-admin получает 403', function () {
    $teacher = User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'И',
        'first_name' => 'И',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);

    $this->actingAs($teacher, 'sanctum')
        ->getJson('/api/v1/users')
        ->assertStatus(403);
});

it('поиск по ФИО и логину работает', function () {
    User::create([
        'login' => 'ivanov_ii',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Иванов',
        'first_name' => 'Иван',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);
    User::create([
        'login' => 'petrov_pp',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Петров',
        'first_name' => 'Пётр',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?search=иванов')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?search=petrov')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('фильтр по роли и is_blocked работает', function () {
    $studentRole = Role::where('code', 'student')->first();
    User::create([
        'login' => 's1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'С',
        'first_name' => 'С',
        'role_id' => $studentRole->id,
        'is_blocked' => true,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?role=student')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?is_blocked=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('возвращает subtitle и profile_id для студента', function () {
    $faculty = Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $group = Group::create([
        'faculty_id' => $faculty->id,
        'name' => '514371',
        'enrollment_year' => 2023,
    ]);

    $studentRole = Role::where('code', 'student')->first();
    $u = User::create([
        'login' => 's1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Коростелёва',
        'first_name' => 'Юлия',
        'role_id' => $studentRole->id,
    ]);
    $student = Student::create([
        'user_id' => $u->id,
        'group_id' => $group->id,
        'record_book_number' => '100001',
        'status' => 'active',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?role=student')
        ->assertOk()
        ->assertJsonPath('data.0.subtitle', 'Группа 514371')
        ->assertJsonPath('data.0.profile_id', $student->id);
});

it('subtitle студента с expelled = "Отчислен"', function () {
    $faculty = Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $group = Group::create([
        'faculty_id' => $faculty->id,
        'name' => '514371',
        'enrollment_year' => 2023,
    ]);
    $u = User::create([
        'login' => 's1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'С',
        'first_name' => 'С',
        'role_id' => Role::where('code', 'student')->first()->id,
    ]);
    Student::create([
        'user_id' => $u->id,
        'group_id' => $group->id,
        'record_book_number' => '100001',
        'status' => 'expelled',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?role=student')
        ->assertOk()
        ->assertJsonPath('data.0.subtitle', 'Отчислен');
});

it('subtitle для teacher и dean', function () {
    $faculty = Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $dept = Department::create([
        'faculty_id' => $faculty->id,
        'name' => 'ПИКС',
        'short_name' => 'ПИКС',
    ]);

    $tu = User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Т',
        'first_name' => 'Т',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);
    Teacher::create(['user_id' => $tu->id, 'department_id' => $dept->id]);

    $du = User::create([
        'login' => 'd1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Д',
        'first_name' => 'Д',
        'role_id' => Role::where('code', 'dean')->first()->id,
    ]);
    DeanEmployee::create(['user_id' => $du->id, 'faculty_id' => $faculty->id]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?role=teacher')
        ->assertOk()
        ->assertJsonPath('data.0.subtitle', 'Кафедра ПИКС');

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?role=dean')
        ->assertOk()
        ->assertJsonPath('data.0.subtitle', 'Факультет ФКП');
});

it('admin создаёт нового admin с credentials', function () {
    $response = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/users', [
            'last_name' => 'Новый',
            'first_name' => 'Админ',
            'middle_name' => 'Петрович',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.last_name', 'Новый')
        ->assertJsonPath('data.role.code', 'admin')
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonStructure(['credentials' => ['login', 'temporary_password']]);

    $created = User::where('last_name', 'Новый')->first();
    expect($created->must_change_password)->toBeTrue();
    expect($created->role->code)->toBe('admin');
});

it('POST /users с явным логином и проверкой уникальности', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/users', [
            'last_name' => 'А',
            'first_name' => 'А',
            'login' => 'custom_admin',
        ])
        ->assertCreated()
        ->assertJsonPath('credentials.login', 'custom_admin');

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/users', [
            'last_name' => 'Б',
            'first_name' => 'Б',
            'login' => 'custom_admin',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['login']);
});

it('блокировка отзывает токены и запрещает вход', function () {
    $role = Role::where('code', 'teacher')->first();
    $user = User::create([
        'login' => 'victim',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Ж',
        'first_name' => 'Ж',
        'role_id' => $role->id,
    ]);
    // Создаём токен — пользователь «залогинен»
    $user->createToken('test');
    expect($user->tokens()->count())->toBe(1);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/block")
        ->assertOk()
        ->assertJsonPath('data.is_blocked', true);

    // Токены отозваны
    expect($user->fresh()->tokens()->count())->toBe(0);

    // Попытка входа → 422
    $this->postJson('/api/v1/auth/login', [
        'login' => 'victim',
        'password' => 'P1!',
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['login']);
});

it('нельзя заблокировать самого себя', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$this->admin->id}/block")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Нельзя заблокировать собственную учётную запись.');
});

it('нельзя заблокировать уже заблокированного', function () {
    $role = Role::where('code', 'teacher')->first();
    $user = User::create([
        'login' => 'already_blocked',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Б',
        'first_name' => 'Б',
        'role_id' => $role->id,
        'is_blocked' => true,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/block")
        ->assertStatus(422)
        ->assertJsonPath('message', 'Учётная запись уже заблокирована.');
});

it('unblock разблокирует пользователя', function () {
    $role = Role::where('code', 'teacher')->first();
    $user = User::create([
        'login' => 'blocked_user',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Б',
        'first_name' => 'Б',
        'role_id' => $role->id,
        'is_blocked' => true,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/unblock")
        ->assertOk()
        ->assertJsonPath('data.is_blocked', false);

    expect($user->fresh()->is_blocked)->toBeFalse();
});

it('unblock на активном пользователе → 422', function () {
    $role = Role::where('code', 'teacher')->first();
    $user = User::create([
        'login' => 'active_user',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'А',
        'first_name' => 'А',
        'role_id' => $role->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/unblock")
        ->assertStatus(422)
        ->assertJsonPath('message', 'Учётная запись не заблокирована.');
});

it('reset-password возвращает credentials и отзывает токены', function () {
    $role = Role::where('code', 'teacher')->first();
    $user = User::create([
        'login' => 'target_user',
        'password_hash' => Hash::make('OldPass123!'),
        'last_name' => 'Ц',
        'first_name' => 'Ц',
        'role_id' => $role->id,
    ]);
    $user->createToken('test');

    $response = $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$user->id}/reset-password");

    $response->assertOk()
        ->assertJsonPath('message', 'Пароль сброшен.')
        ->assertJsonPath('credentials.login', 'target_user')
        ->assertJsonStructure(['credentials' => ['login', 'temporary_password']]);

    expect($user->fresh()->tokens()->count())->toBe(0);
    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('нельзя сбросить свой пароль через reset-password', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson("/api/v1/users/{$this->admin->id}/reset-password")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Для смены собственного пароля используйте раздел «Смена пароля».');
});

it('404 при блокировке несуществующего пользователя', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/users/99999/block')
        ->assertStatus(404);
});

it('сортировка по login работает', function () {
    User::create([
        'login' => 'zzz',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'А',
        'first_name' => 'А',
        'role_id' => Role::where('code', 'teacher')->first()->id,
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/users?sort_by=login&sort_dir=asc')
        ->assertOk()
        ->assertJsonPath('data.0.login', 'admin_root')
        ->assertJsonPath('data.1.login', 'zzz');
});