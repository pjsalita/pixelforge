<?php

use App\Models\Generation;
use App\Models\User;

test('guests cannot watch generation status', function () {
    $this->getJson(route('generations.watch'))
        ->assertUnauthorized();
});

test('watch returns pending generations for the authenticated user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $pending = Generation::factory()->for($user)->processing()->create([
        'prompt' => 'still going',
    ]);
    Generation::factory()->for($user)->succeeded()->create();
    Generation::factory()->for($other)->processing()->create();

    $this->actingAs($user)
        ->getJson(route('generations.watch'))
        ->assertOk()
        ->assertJsonCount(1, 'pending')
        ->assertJsonPath('pending.0.id', $pending->id)
        ->assertJsonPath('pending.0.status', 'processing')
        ->assertJsonPath('finished', []);
});

test('watch reports finished generations that were previously pending', function () {
    $user = User::factory()->create();

    $finished = Generation::factory()->for($user)->succeeded()->create([
        'prompt' => 'all done',
    ]);
    $stillPending = Generation::factory()->for($user)->create();

    $this->actingAs($user)
        ->getJson(route('generations.watch', [
            'ids' => [$finished->id, $stillPending->id],
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'pending')
        ->assertJsonPath('pending.0.id', $stillPending->id)
        ->assertJsonCount(1, 'finished')
        ->assertJsonPath('finished.0.id', $finished->id)
        ->assertJsonPath('finished.0.status', 'succeeded');
});

test('shared inertia props include hasPendingGenerations', function () {
    $user = User::factory()->create();
    Generation::factory()->for($user)->processing()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hasPendingGenerations', true));
});
