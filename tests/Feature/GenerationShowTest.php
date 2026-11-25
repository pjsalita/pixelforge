<?php

use App\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot view a generation', function () {
    $generation = Generation::factory()->succeeded()->create();

    $this->get(route('generations.show', $generation))
        ->assertRedirect(route('login'));
});

test('users can view their own generation details', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->succeeded()->create([
        'prompt' => 'ref',
        'pixelforge_id' => 'gen_01M887FB5MT2HBECDTTT14AW54',
        'usage' => [
            'input_text_tokens' => 1,
            'input_image_tokens' => 0,
            'output_tokens' => 6450,
            'reasoning_tokens' => 7165,
            'total_tokens' => 13616,
        ],
    ]);

    $this->actingAs($user)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Show')
            ->where('generation.uuid', $generation->uuid)
            ->where('generation.pixelforge_id', 'gen_01M887FB5MT2HBECDTTT14AW54')
            ->where('generation.prompt', 'ref')
            ->where('generation.status', 'succeeded')
            ->where('generation.usage.total_tokens', 13616)
            ->where('generation.image_url', $generation->image_url)
            ->where('hasPending', false)
        );
});

test('users cannot view another users generation', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $generation = Generation::factory()->for($other)->succeeded()->create();

    $this->actingAs($user)
        ->get(route('generations.show', $generation))
        ->assertForbidden();
});

test('pending generation details report hasPending', function () {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->processing()->create();

    $this->actingAs($user)
        ->get(route('generations.show', $generation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasPending', true)
            ->where('generation.status', 'processing')
        );
});
