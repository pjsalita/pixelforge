<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\UsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request, UsageReport $usageReport): Response
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $endDate = isset($validated['end_date'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['end_date'])->utc()
            : CarbonImmutable::now('UTC')->startOfDay();

        $startDate = isset($validated['start_date'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['start_date'])->utc()
            : $endDate->subDays(29);

        if ($startDate->diffInDays($endDate) > 91) {
            $startDate = $endDate->subDays(91);
        }

        return Inertia::render('admin/Report', [
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
            'report' => $usageReport->build($startDate, $endDate),
        ]);
    }
}
