<?php

use App\Models\User;

test('admin create command creates a new admin user', function () {
    $this->artisan('admin:create', [
        'email' => 'ops@example.com',
        '--name' => 'Ops',
        '--password' => 'password123',
        '--credits' => '50',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'ops@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->is_admin)->toBeTrue()
        ->and($user->name)->toBe('Ops')
        ->and($user->credit_balance)->toBe('50.000000000');
});

test('admin create command promotes an existing user', function () {
    $user = User::factory()->create([
        'email' => 'member@example.com',
        'is_admin' => false,
    ]);

    $this->artisan('admin:create', [
        'email' => 'member@example.com',
        '--name' => 'Promoted',
        '--password' => 'password123',
    ])->assertSuccessful();

    expect($user->fresh()->is_admin)->toBeTrue()
        ->and($user->fresh()->name)->toBe('Promoted');
});
