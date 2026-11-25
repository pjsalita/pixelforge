<?php

namespace App\Services\Admin;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UsageReport
{
    public function __construct(private PixelforgeClient $client) {}

    /**
     * @return array{
     *     start_date: string,
     *     end_date: string,
     *     days: list<array{
     *         date: string,
     *         credit_spend_usd: string,
     *         provider_cost_usd: string,
     *         pixelforge_usage_usd: string,
     *         provider_delta_usd: string,
     *         profit_usd: string,
     *         generations: int
     *     }>,
     *     users: list<array{
     *         user_id: int,
     *         name: string,
     *         email: string,
     *         credit_spend_usd: string,
     *         provider_cost_usd: string,
     *         profit_usd: string,
     *         generations: int
     *     }>,
     *     totals: array{
     *         credit_spend_usd: string,
     *         provider_cost_usd: string,
     *         pixelforge_usage_usd: string,
     *         provider_delta_usd: string,
     *         profit_usd: string,
     *         generations: int
     *     }
     * }
     */
    public function build(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $start = $startDate->startOfDay();
        $end = $endDate->endOfDay();

        $ourByDay = $this->ourCostsByDay($start, $end);
        $ourByUser = $this->ourCostsByUser($start, $end);
        $usage = $this->client->usage($start->toDateString(), $endDate->toDateString());
        $pixelforgeByDay = collect($usage['data'])->keyBy('date');

        $days = [];
        $totals = [
            'credit_spend_usd' => Money::zero(),
            'provider_cost_usd' => Money::zero(),
            'pixelforge_usage_usd' => Money::zero(),
            'generations' => 0,
        ];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $ours = $ourByDay->get($date, [
                'credit_spend_usd' => Money::zero(),
                'provider_cost_usd' => Money::zero(),
                'generations' => 0,
            ]);
            $pixelforgeCost = Money::of((string) ($pixelforgeByDay->get($date)['cost_usd'] ?? Money::zero()));

            $creditSpend = Money::of($ours['credit_spend_usd']);
            $providerCost = Money::of($ours['provider_cost_usd']);
            $profit = Money::subtract($creditSpend, $providerCost);
            $delta = Money::subtract($providerCost, $pixelforgeCost);

            $days[] = [
                'date' => $date,
                'credit_spend_usd' => $creditSpend,
                'provider_cost_usd' => $providerCost,
                'pixelforge_usage_usd' => $pixelforgeCost,
                'provider_delta_usd' => $delta,
                'profit_usd' => $profit,
                'generations' => (int) $ours['generations'],
            ];

            $totals['credit_spend_usd'] = Money::add($totals['credit_spend_usd'], $creditSpend);
            $totals['provider_cost_usd'] = Money::add($totals['provider_cost_usd'], $providerCost);
            $totals['pixelforge_usage_usd'] = Money::add($totals['pixelforge_usage_usd'], $pixelforgeCost);
            $totals['generations'] += (int) $ours['generations'];
        }

        $users = $ourByUser->map(function (array $row): array {
            $creditSpend = Money::of($row['credit_spend_usd']);
            $providerCost = Money::of($row['provider_cost_usd']);

            return [
                'user_id' => (int) $row['user_id'],
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'credit_spend_usd' => $creditSpend,
                'provider_cost_usd' => $providerCost,
                'profit_usd' => Money::subtract($creditSpend, $providerCost),
                'generations' => (int) $row['generations'],
            ];
        })->values()->all();

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $endDate->toDateString(),
            'days' => $days,
            'users' => $users,
            'totals' => [
                'credit_spend_usd' => $totals['credit_spend_usd'],
                'provider_cost_usd' => $totals['provider_cost_usd'],
                'pixelforge_usage_usd' => $totals['pixelforge_usage_usd'],
                'provider_delta_usd' => Money::subtract($totals['provider_cost_usd'], $totals['pixelforge_usage_usd']),
                'profit_usd' => Money::subtract($totals['credit_spend_usd'], $totals['provider_cost_usd']),
                'generations' => $totals['generations'],
            ],
        ];
    }

    /**
     * @return Collection<string, array{credit_spend_usd: string, provider_cost_usd: string, generations: int}>
     */
    private function ourCostsByDay(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$start, $end])
            ->selectRaw('DATE(completed_at) as date')
            ->selectRaw('COALESCE(SUM(actual_cost_usd), 0) as credit_spend_usd')
            ->selectRaw('COALESCE(SUM(provider_cost_usd), 0) as provider_cost_usd')
            ->selectRaw('COUNT(*) as generations')
            ->groupBy(DB::raw('DATE(completed_at)'))
            ->orderBy('date')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (string) $row->date => [
                    'credit_spend_usd' => Money::of((string) $row->credit_spend_usd),
                    'provider_cost_usd' => Money::of((string) $row->provider_cost_usd),
                    'generations' => (int) $row->generations,
                ],
            ]);
    }

    /**
     * @return Collection<int, array{user_id: int, name: string, email: string, credit_spend_usd: string, provider_cost_usd: string, generations: int}>
     */
    private function ourCostsByUser(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return Generation::query()
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->where('generations.status', GenerationStatus::Succeeded)
            ->whereNotNull('generations.completed_at')
            ->whereBetween('generations.completed_at', [$start, $end])
            ->select([
                'users.id as user_id',
                'users.name',
                'users.email',
            ])
            ->selectRaw('COALESCE(SUM(generations.actual_cost_usd), 0) as credit_spend_usd')
            ->selectRaw('COALESCE(SUM(generations.provider_cost_usd), 0) as provider_cost_usd')
            ->selectRaw('COUNT(*) as generations')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('credit_spend_usd')
            ->get()
            ->map(fn ($row): array => [
                'user_id' => (int) $row->user_id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'credit_spend_usd' => Money::of((string) $row->credit_spend_usd),
                'provider_cost_usd' => Money::of((string) $row->provider_cost_usd),
                'generations' => (int) $row->generations,
            ]);
    }
}
