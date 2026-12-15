<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

function passwordUser(string $password = 'OldPass@123'): User
{
    return User::factory()->create(['password' => Hash::make($password)]);
}

function userWithUpdateUsersPermission(string $password = 'OldPass@123'): User
{
    $user = passwordUser($password);
    $user->givePermissionTo(Permission::findOrCreate('update users'));

    return $user;
}

it('changes own password with correct current password', function () {
    $user = passwordUser();

    $response = $this->actingAs($user)->putJson('/api/user/password', [
        'current_password' => 'OldPass@123',
        'new_password' => 'NewPass@456',
        'new_password_confirmation' => 'NewPass@456',
    ]);

    $response->assertOk();
    expect(Hash::check('NewPass@456', $user->fresh()->password))->toBeTrue();
});

it('rejects wrong current password', function () {
    $user = passwordUser();

    $response = $this->actingAs($user)->putJson('/api/user/password', [
        'current_password' => 'Wrong@123',
        'new_password' => 'NewPass@456',
        'new_password_confirmation' => 'NewPass@456',
    ]);

    $response->assertStatus(422);
    expect(Hash::check('OldPass@123', $user->fresh()->password))->toBeTrue();
});

it('rejects weak new password', function () {
    $user = passwordUser();

    $response = $this->actingAs($user)->putJson('/api/user/password', [
        'current_password' => 'OldPass@123',
        'new_password' => 'weakpass',
        'new_password_confirmation' => 'weakpass',
    ]);

    $response->assertStatus(422)->assertJsonValidationErrors(['new_password']);
});

it('rejects unconfirmed new password', function () {
    $user = passwordUser();

    $response = $this->actingAs($user)->putJson('/api/user/password', [
        'current_password' => 'OldPass@123',
        'new_password' => 'NewPass@456',
        'new_password_confirmation' => 'Different@456',
    ]);

    $response->assertStatus(422)->assertJsonValidationErrors(['new_password']);
});

it('requires authentication to change password', function () {
    $this->putJson('/api/user/password', [])->assertStatus(401);
});

it('admin resets another user password', function () {
    $admin = passwordUser();
    $admin->givePermissionTo(Permission::findOrCreate('update users'));
    $target = passwordUser();

    $response = $this->actingAs($admin)->postJson("/api/users/{$target->id}/reset-password", [
        'password' => 'ResetPass@789',
        'password_confirmation' => 'ResetPass@789',
    ]);

    $response->assertOk();
    expect(Hash::check('ResetPass@789', $target->fresh()->password))->toBeTrue();
});

it('blocks admin self-reset via reset endpoint', function () {
    $admin = passwordUser();
    $admin->givePermissionTo(Permission::findOrCreate('update users'));

    $response = $this->actingAs($admin)->postJson("/api/users/{$admin->id}/reset-password", [
        'password' => 'ResetPass@789',
        'password_confirmation' => 'ResetPass@789',
    ]);

    $response->assertStatus(422);
    expect(Hash::check('OldPass@123', $admin->fresh()->password))->toBeTrue();
});

it('rejects weak password on admin reset', function () {
    $admin = passwordUser();
    $admin->givePermissionTo(Permission::findOrCreate('update users'));
    $target = passwordUser();

    $response = $this->actingAs($admin)->postJson("/api/users/{$target->id}/reset-password", [
        'password' => 'weakpass',
        'password_confirmation' => 'weakpass',
    ]);

    $response->assertStatus(422)->assertJsonValidationErrors(['password']);
});

it('forbids users without update users permission from resetting', function () {
    $user = passwordUser();
    $target = passwordUser();

    $this->actingAs($user)->postJson("/api/users/{$target->id}/reset-password", [
        'password' => 'ResetPass@789',
        'password_confirmation' => 'ResetPass@789',
    ])->assertForbidden();
});
