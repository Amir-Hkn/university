<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'sanctum.stateful' => ['localhost:3000'],
    ]);

    $this->withHeader(
        'Origin',
        'http://localhost:3000',
    );
});

it('returns the authenticated session user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/auth/session')
        ->assertOk()
        ->assertExactJson([
            'id' => $user->id,
            'name' => $user->name,
            'role' => 'student',
            'status' => 'active',
        ]);
});

it('returns the correct role for each user', function (string $roleCode,) {
    $this->seed(RoleSeeder::class);

    $role = Role::query()->where('code', $roleCode)->firstOrFail();

    $user = User::factory()->forRole($role)->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/auth/session')
        ->assertOk()
        ->assertJsonPath('role', $roleCode);
})->with([
    'student',
    'teacher',
    'education',
    'store_management',
    'site_admin',
    'support',
]);

it('rejects unauthenticated users', function () {
    $this->getJson('/api/auth/session')->assertUnauthorized();
});

it('rejects suspended users', function () {
    $user = User::factory()->suspended()->create();

    $this->actingAs($user, 'web')->getJson('/api/auth/session')->assertForbidden();
});

it('rejects unauthenticated non-stateful requests', function () {
    $this->withHeader(
        'Origin',
        'https://untrusted.example',
    )->getJson('/api/auth/session')->assertUnauthorized();
});

it('rejects token-only authentication', function () {
    $user = User::factory()->create();

    $token = $user->createToken('android-phone');

    $this->withToken($token->plainTextToken)->getJson('/api/auth/session')->assertUnauthorized();
});

it('does not expose sensitive user attributes', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/auth/session')
        ->assertOk()
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('remember_token')
        ->assertJsonMissingPath('role_id')
        ->assertJsonMissingPath('mobile')
        ->assertJsonMissingPath('email');
});

it('prevents caching authenticated session responses', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user, 'web')->getJson('/api/auth/session')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
});

it('returns the updated role after a role change', function () {
    $this->seed(RoleSeeder::class);

    $user = User::factory()->create();

    $teacherRole = Role::query()->where('code', 'teacher')->firstOrFail();

    $user->role()->associate($teacherRole);
    $user->save();

    $this->actingAs($user->fresh(), 'web')
        ->getJson('/api/auth/session')
        ->assertOk()
        ->assertJsonPath('role', 'teacher');
});
