<?php

use App\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('dashboard shows billing and generation stats for the authenticated user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Generation::factory()->succeeded()->create([
        'user_id' => $user->id,
        'prompt' => 'galaxy nebula glow',
        'actual_cost_usd' => '0.250000000',
        'completed_at' => now('UTC'),
        'created_at' => now('UTC'),
    ]);

    Generation::factory()->succeeded()->create([
        'user_id' => $user->id,
        'actual_cost_usd' => '0.200995000',
        'completed_at' => now('UTC')->subDays(2),
        'created_at' => now('UTC')->subDays(2),
    ]);

    Generation::factory()->failed()->create([
        'user_id' => $user->id,
        'prompt' => '[fail] another fail',
        'created_at' => now('UTC')->subHour(),
        'completed_at' => now('UTC')->subHour(),
    ]);

    Generation::factory()->failed()->create([
        'user_id' => $user->id,
        'created_at' => now('UTC')->subDays(1),
        'completed_at' => now('UTC')->subDays(1),
    ]);

    Generation::factory()->processing()->create([
        'user_id' => $user->id,
        'created_at' => now('UTC'),
    ]);

    Generation::factory()->succeeded()->create([
        'user_id' => $other->id,
        'actual_cost_usd' => '9.990000000',
        'completed_at' => now('UTC'),
        'created_at' => now('UTC'),
    ]);

    Generation::factory()->succeeded()->create([
        'user_id' => $user->id,
        'actual_cost_usd' => '5.000000000',
        'completed_at' => now('UTC')->subDays(40),
        'created_at' => now('UTC')->subDays(40),
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('stats.billed_today_usd', '0.250000000')
            ->where('stats.billed_last_30_days_usd', '0.450995000')
            ->where('stats.generations_last_30_days', 5)
            ->where('stats.failed_last_30_days', 2)
            ->where('stats.in_progress', 1)
            ->has('recentGenerations', 6)
            ->where('hasPending', true)
        );
});

test('dashboard shows empty stats when the user has no generations', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('stats.billed_today_usd', '0.000000000')
            ->where('stats.billed_last_30_days_usd', '0.000000000')
            ->where('stats.generations_last_30_days', 0)
            ->where('stats.failed_last_30_days', 0)
            ->where('stats.in_progress', 0)
            ->has('recentGenerations', 0)
            ->where('hasPending', false)
        );
});
