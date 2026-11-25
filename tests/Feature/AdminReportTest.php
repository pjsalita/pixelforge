<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.pixelforge.key' => 'pk_test',
        'services.pixelforge.webhook_secret' => 'whsec_test',
        'services.pixelforge.base_url' => 'https://pixelforge.promptedit.dev/v1',
        'services.pixelforge.markup' => '0.25',
    ]);
});

test('non admins cannot view the report', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('admin.report'))
        ->assertForbidden();
});

test('admins can view the report with pixelforge usage reconciliation', function () {
    Http::preventStrayRequests();

    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Ada Lovelace']);

    $completedAt = now()->utc()->startOfDay()->addHours(3);

    Generation::factory()->for($customer)->succeeded()->create([
        'completed_at' => $completedAt,
        'actual_cost_usd' => '0.125000000',
        'provider_cost_usd' => '0.100000000',
    ]);

    Http::fake([
        'https://pixelforge.promptedit.dev/v1/usage*' => Http::response([
            'object' => 'usage',
            'start_date' => $completedAt->toDateString(),
            'end_date' => $completedAt->toDateString(),
            'data' => [
                [
                    'date' => $completedAt->toDateString(),
                    'generations' => 1,
                    'input_text_tokens' => 10,
                    'input_image_tokens' => 0,
                    'output_tokens' => 1100,
                    'reasoning_tokens' => 500,
                    'cost_usd' => '0.100000000',
                ],
            ],
            'total' => [
                'generations' => 1,
                'input_text_tokens' => 10,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 500,
                'cost_usd' => '0.100000000',
            ],
        ]),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.report', [
            'start_date' => $completedAt->toDateString(),
            'end_date' => $completedAt->toDateString(),
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Report')
            ->where('report.totals.credit_spend_usd', '0.125000000')
            ->where('report.totals.provider_cost_usd', '0.100000000')
            ->where('report.totals.pixelforge_usage_usd', '0.100000000')
            ->where('report.totals.provider_delta_usd', '0.000000000')
            ->where('report.totals.profit_usd', '0.025000000')
            ->has('report.users', 1)
            ->where('report.users.0.name', 'Ada Lovelace'));
});
