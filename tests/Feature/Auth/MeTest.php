<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(\Database\Seeders\RolesSeeder::class);
});

it('возвращает текущего пользователя', function () {
    $user = createUserWithRole('dean');

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/auth/me');

    $response->assertOk()
        ->assertJsonPath('user.login', $user->login)
        ->assertJsonPath('user.role.code', 'dean');
});

it('возвращает 401 без токена', function () {
    $this->getJson('/api/v1/auth/me')->assertStatus(401);
});

function createUserWithRole(string $roleCode, array $overrides = []): User
{
    $role = Role::where('code', $roleCode)->firstOrFail();

    return User::create(array_merge([
        'login' => 'user_' . uniqid(),
        'password_hash' => Hash::make('Password1!'),
        'last_name' => 'Фамилия',
        'first_name' => 'Имя',
        'role_id' => $role->id,
    ], $overrides));
}

it('возвращает profile студента', function () {
    $faculty = \App\Models\Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $group = \App\Models\Group::create([
        'faculty_id' => $faculty->id,
        'name' => '514371',
        'enrollment_year' => 2023,
    ]);

    $role = \App\Models\Role::where('code', 'student')->first();
    $user = User::create([
        'login' => 's1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Коростелёва',
        'first_name' => 'Юлия',
        'role_id' => $role->id,
    ]);
    $student = \App\Models\Student::create([
        'user_id' => $user->id,
        'group_id' => $group->id,
        'record_book_number' => '100001',
        'status' => 'active',
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.profile.type', 'student')
        ->assertJsonPath('user.profile.student_id', $student->id)
        ->assertJsonPath('user.profile.faculty_id', $faculty->id)
        ->assertJsonPath('user.profile.group.name', '514371');
});

it('возвращает profile преподавателя', function () {
    $faculty = \App\Models\Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $dept = \App\Models\Department::create([
        'faculty_id' => $faculty->id,
        'name' => 'ПИКС',
        'short_name' => 'ПИКС',
    ]);
    $role = \App\Models\Role::where('code', 'teacher')->first();
    $user = User::create([
        'login' => 't1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Иванов',
        'first_name' => 'Иван',
        'role_id' => $role->id,
    ]);
    \App\Models\Teacher::create([
        'user_id' => $user->id,
        'department_id' => $dept->id,
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.profile.type', 'teacher')
        ->assertJsonPath('user.profile.faculty_id', $faculty->id)
        ->assertJsonPath('user.profile.department.short_name', 'ПИКС');
});

it('возвращает profile декана', function () {
    $faculty = \App\Models\Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $role = \App\Models\Role::where('code', 'dean')->first();
    $user = User::create([
        'login' => 'd1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Сидорова',
        'first_name' => 'Анна',
        'role_id' => $role->id,
    ]);
    \App\Models\DeanEmployee::create([
        'user_id' => $user->id,
        'faculty_id' => $faculty->id,
    ]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.profile.type', 'dean')
        ->assertJsonPath('user.profile.faculty_id', $faculty->id);
});

it('возвращает profile админа', function () {
    $admin = \App\Models\User::create([
        'login' => 'a1',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Админ',
        'first_name' => 'С',
        'role_id' => \App\Models\Role::where('code', 'admin')->first()->id,
    ]);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.profile.type', 'admin');
});

it('возвращает 423 на модифицирующих эндпоинтах при must_change_password', function () {
    $faculty = \App\Models\Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
    $role = \App\Models\Role::where('code', 'dean')->first();
    $user = User::create([
        'login' => 'd_temp',
        'password_hash' => Hash::make('Temp1234!'),
        'last_name' => 'Временный',
        'first_name' => 'Пароль',
        'role_id' => $role->id,
        'must_change_password' => true,
    ]);
    \App\Models\DeanEmployee::create(['user_id' => $user->id, 'faculty_id' => $faculty->id]);

    // GET — разрешён
    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/faculties')
        ->assertOk();

    // POST — заблокирован
    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/faculties', ['name' => 'X', 'short_name' => 'X'])
        ->assertStatus(423)
        ->assertJsonPath('code', 'password_change_required');

    // PATCH — заблокирован
    $faculty2 = \App\Models\Faculty::create(['name' => 'Ф2', 'short_name' => 'Ф2']);
    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/v1/faculties/{$faculty2->id}", ['name' => 'Новое'])
        ->assertStatus(423);
});
