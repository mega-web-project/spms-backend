<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const NEW_USER = ['full_name' => 'New Person', 'email' => 'new@example.com', 'password' => 'long-enough-1'];

test('only an admin can manage users', function (string $role) {
    $admin = userWithRole('admin');
    $user = userWithRole($role);

    asUser($user)->postJson('/api/v1/admin/register', NEW_USER + ['role' => 'admin'])->assertForbidden();
    asUser($user)->getJson('/api/v1/admin/users')->assertForbidden();
    asUser($user)->putJson("/api/v1/admin/update/users/{$admin->id}", [
        'full_name' => 'Taken', 'email' => $admin->email, 'password' => 'taken-over-1',
    ])->assertForbidden();
    asUser($user)->postJson("/api/v1/admin/activate-or-deactivate/{$admin->id}")->assertForbidden();

    expect(User::where('email', 'new@example.com')->exists())->toBeFalse()
        ->and($admin->fresh()->password)->toBe($admin->password)
        ->and($admin->fresh()->status)->toBe('active');
})->with(['security', 'supervisor', 'warehouse', 'safety_officer', 'logistics']);

test('an admin can create every role the form offers, without receiving their token', function (string $role) {
    asUser(userWithRole('admin'))
        ->postJson('/api/v1/admin/register', NEW_USER + ['role' => $role])
        ->assertCreated()
        ->assertJsonPath('user.role', $role)
        ->assertJsonMissingPath('token');
})->with(['admin', 'supervisor', 'security', 'warehouse', 'safety_officer', 'logistics']);

test('a made-up role is rejected', function () {
    $user = userWithRole('security');

    asUser(userWithRole('admin'))->putJson("/api/v1/admin/update/users/{$user->id}", [
        'full_name' => $user->full_name, 'email' => $user->email, 'role' => 'banana',
    ])->assertJsonValidationErrors('role');
});

test('safety officers reach inspections but not gate records', function () {
    $officer = userWithRole('safety_officer');

    asUser($officer)->getJson('/api/v1/security/inspection/locations')->assertOk();
    asUser($officer)->getJson('/api/v1/security/vehicles')->assertForbidden();
    asUser($officer)->getJson('/api/v1/security/check-out/history')->assertForbidden();
});

test('logistics reaches only the vehicle and driver lists of the gate records', function () {
    foreach (['vehicles', 'drivers', 'visitors/getchecked', 'goods', 'alerts', 'reports/statistics', 'check-out/history', 'system-logs', 'inspection/locations'] as $path) {
        $logisticsMay = in_array($path, ['vehicles', 'drivers'], true);

        asUser(userWithRole('logistics'))->getJson("/api/v1/security/{$path}")->assertStatus($logisticsMay ? 200 : 403);
    }
});

test('gate staff keep their access', function (string $role) {
    $user = userWithRole($role);

    foreach (['vehicles', 'drivers', 'visitors/getchecked', 'goods', 'alerts', 'reports/statistics', 'inspection/locations'] as $path) {
        asUser($user)->getJson("/api/v1/security/{$path}")->assertOk();
    }
})->with(['admin', 'supervisor', 'security', 'warehouse']);

test('deactivating a user ends their session and blocks login', function () {
    $guard = userWithRole('security');
    $token = $guard->createToken('t')->plainTextToken;

    asUser(userWithRole('admin'))->postJson("/api/v1/admin/activate-or-deactivate/{$guard->id}")->assertOk();

    asToken($token)->getJson('/api/v1/security/vehicles')->assertUnauthorized();
    asGuest()->postJson('/api/v1/auth/login', ['email' => $guard->email, 'password' => 'password'])
        ->assertForbidden()
        ->assertJsonMissingPath('token');
});

test('a user deactivated before this rule existed is also stopped', function () {
    $guard = userWithRole('security');
    $token = $guard->createToken('t')->plainTextToken;
    User::whereKey($guard->id)->update(['status' => 'inactive']);

    asToken($token)->getJson('/api/v1/security/vehicles')->assertUnauthorized();
    expect($guard->tokens()->count())->toBe(0);
});

test('the last active admin cannot be deactivated or demoted', function () {
    $admin = userWithRole('admin');
    userWithRole('admin', ['status' => 'inactive']);

    asUser($admin)->postJson("/api/v1/admin/activate-or-deactivate/{$admin->id}")->assertUnprocessable();
    asUser($admin)->putJson("/api/v1/admin/update/users/{$admin->id}", [
        'full_name' => $admin->full_name, 'email' => $admin->email, 'role' => 'security',
    ])->assertUnprocessable();

    expect($admin->fresh())->role->toBe('admin')->status->toBe('active');
});

test('logging out ends the session for every role', function (string $role) {
    $token = userWithRole($role)->createToken('t')->plainTextToken;

    asToken($token)->postJson('/api/v1/admin/logout')->assertOk();
    asToken($token)->getJson('/api/v1/security/inspection/locations')->assertUnauthorized();
})->with(['security', 'safety_officer']);

test('login is blocked for a while after five wrong passwords', function () {
    $guard = userWithRole('security');
    $attempt = fn (string $password) => asGuest()->postJson('/api/v1/auth/login', ['email' => $guard->email, 'password' => $password]);

    foreach (range(1, 5) as $_) {
        $attempt('wrong')->assertUnauthorized();
    }
    $attempt('password')->assertTooManyRequests();

    $this->travel(61)->seconds();
    $attempt('password')->assertOk()->assertJsonStructure(['user', 'token']);
});
