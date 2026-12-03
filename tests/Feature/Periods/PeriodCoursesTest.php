<?php

use App\Models\Curriculum;
use App\Models\DeanEmployee;
use App\Models\Department;
use App\Models\Discipline;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Module;
use App\Models\RatingPeriod;
use App\Models\Role;
use App\Models\User;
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
    $this->faculty = Faculty::create(['name' => 'ФКП', 'short_name' => 'ФКП']);
});

it('создаёт период с courses', function () {
    $response = $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/periods', [
            'faculty_id' => $this->faculty->id,
            'name' => 'Осень 2025',
            'academic_year' => 2025,
            'semester' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-31',
            'courses' => [2, 3],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.courses', [2, 3])
        ->assertJsonPath('data.status', 'closed');
});

it('422 если courses пустой', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/periods', [
            'faculty_id' => $this->faculty->id,
            'name' => 'Осень 2025',
            'academic_year' => 2025,
            'semester' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-31',
            'courses' => [],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['courses'])
        ->assertJsonPath('errors.courses.0', 'Выберите хотя бы один курс.');
});

it('декан создаёт период — faculty_id из токена, status closed', function () {
    $deanUser = User::create([
        'login' => 'dean',
        'password_hash' => Hash::make('P1!'),
        'last_name' => 'Д',
        'first_name' => 'Д',
        'role_id' => Role::where('code', 'dean')->first()->id,
    ]);
    DeanEmployee::create(['user_id' => $deanUser->id, 'faculty_id' => $this->faculty->id]);

    $response = $this->actingAs($deanUser, 'sanctum')
        ->postJson('/api/v1/periods', [
            'faculty_id' => 99999, // игнорируется
            'name' => 'Осень 2025',
            'academic_year' => 2025,
            'semester' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-31',
            'courses' => [2],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.faculty_id', $this->faculty->id)
        ->assertJsonPath('data.status', 'closed');
});

it('409 при пересечении — тот же факультет, даты, курсы', function () {
    RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Существующий',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [2, 3],
        'status' => 'closed',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/periods', [
            'faculty_id' => $this->faculty->id,
            'name' => 'Новый',
            'academic_year' => 2025,
            'semester' => 2,
            'start_date' => '2025-10-01',
            'end_date' => '2026-01-15',
            'courses' => [3, 4],
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'period_overlap');
});

it('force=true создаёт период несмотря на пересечение', function () {
    RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Существующий',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [2, 3],
        'status' => 'closed',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/periods', [
            'faculty_id' => $this->faculty->id,
            'name' => 'Новый',
            'academic_year' => 2025,
            'semester' => 2,
            'start_date' => '2025-10-01',
            'end_date' => '2026-01-15',
            'courses' => [3, 4],
            'force' => true,
        ])
        ->assertCreated();
});

it('не пересекается, если курсы не пересекаются', function () {
    RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Первый',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [1, 2],
        'status' => 'closed',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->postJson('/api/v1/periods', [
            'faculty_id' => $this->faculty->id,
            'name' => 'Второй',
            'academic_year' => 2025,
            'semester' => 1,
            'start_date' => '2025-09-01',
            'end_date' => '2025-12-31',
            'courses' => [3, 4],
        ])
        ->assertCreated();
});

it('PATCH разрешён для closed периода', function () {
    $period = RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Старое',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [1, 2],
        'status' => 'closed',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/periods/{$period->id}", [
            'name' => 'Новое',
            'courses' => [1, 2, 3],
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Новое')
        ->assertJsonPath('data.courses', [1, 2, 3]);
});

it('PATCH запрещён для open периода', function () {
    $period = RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Открытый',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [1],
        'status' => 'open',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->patchJson("/api/v1/periods/{$period->id}", ['name' => 'Новое'])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Нельзя изменить открытый период.');
});

it('GET /periods возвращает faculty и courses', function () {
    RatingPeriod::create([
        'faculty_id' => $this->faculty->id,
        'name' => 'Период',
        'academic_year' => 2025,
        'semester' => 1,
        'start_date' => '2025-09-01',
        'end_date' => '2025-12-31',
        'courses' => [2, 3],
        'status' => 'closed',
    ]);

    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/periods')
        ->assertOk()
        ->assertJsonPath('data.0.faculty.short_name', 'ФКП')
        ->assertJsonPath('data.0.courses', [2, 3]);
});

it('GET /periods per_page=100 работает', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/periods?per_page=100')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});
