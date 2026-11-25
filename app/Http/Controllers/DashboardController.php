<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $now = CarbonImmutable::now('UTC');
        $startOfToday = $now->startOfDay();
        $startOfPeriod = $now->subDays(30);

        $baseQuery = Generation::query()->whereBelongsTo($user);

        $billedToday = (string) (clone $baseQuery)
            ->where('status', GenerationStatus::Succeeded)
            ->where('completed_at', '>=', $startOfToday)
            ->sum('actual_cost_usd');

        $billedLast30Days = (string) (clone $baseQuery)
            ->where('status', GenerationStatus::Succeeded)
            ->where('completed_at', '>=', $startOfPeriod)
            ->sum('actual_cost_usd');

        $generationCounts = (clone $baseQuery)
            ->where('created_at', '>=', $startOfPeriod)
            ->select([
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed"),
            ])
            ->first();

        $inProgress = (clone $baseQuery)
            ->whereIn('status', [
                GenerationStatus::Queued,
                GenerationStatus::Processing,
            ])
            ->count();

        $recentGenerations = (clone $baseQuery)
            ->latest()
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (Generation $generation): array => $generation->toInertia())
            ->values()
            ->all();

        return Inertia::render('Dashboard', [
            'stats' => [
                'billed_today_usd' => Money::normalize($billedToday),
                'billed_last_30_days_usd' => Money::normalize($billedLast30Days),
                'generations_last_30_days' => (int) ($generationCounts->total ?? 0),
                'failed_last_30_days' => (int) ($generationCounts->failed ?? 0),
                'in_progress' => $inProgress,
            ],
            'recentGenerations' => $recentGenerations,
            'hasPending' => $inProgress > 0,
        ]);
    }
}
