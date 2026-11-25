<?php

namespace App\Http\Controllers;

use App\Actions\Generations\CreateGeneration;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Http\Requests\StoreGenerationRequest;
use App\Models\Generation;
use App\Services\Pricing\PricingCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $statusFilter = $this->resolveStatusFilter($request);

        $generations = Generation::query()
            ->whereBelongsTo($request->user())
            ->when(
                $statusFilter !== null,
                fn ($query) => $query->where('status', $statusFilter),
            )
            ->latest()
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Generation $generation): array => $generation->toInertia());

        $hasPending = Generation::query()
            ->whereBelongsTo($request->user())
            ->whereIn('status', [
                GenerationStatus::Queued,
                GenerationStatus::Processing,
            ])
            ->exists();

        return Inertia::render('generations/Index', [
            'generations' => $generations,
            'hasPending' => $hasPending,
            'filters' => [
                'status' => $statusFilter?->value,
            ],
        ]);
    }

    private function resolveStatusFilter(Request $request): ?GenerationStatus
    {
        $status = $request->string('status')->toString();

        if ($status === '') {
            return null;
        }

        return GenerationStatus::tryFrom($status);
    }

    public function show(Request $request, Generation $generation): Response
    {
        $this->authorize('view', $generation);

        return Inertia::render('generations/Show', [
            'generation' => $generation->toInertia(),
            'hasPending' => $generation->isPending(),
        ]);
    }

    public function watch(Request $request): JsonResponse
    {
        $user = $request->user();

        $knownIds = collect($request->input('ids', []))
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $pending = Generation::query()
            ->whereBelongsTo($user)
            ->whereIn('status', [
                GenerationStatus::Queued,
                GenerationStatus::Processing,
            ])
            ->latest()
            ->latest('id')
            ->get(['id', 'uuid', 'status', 'prompt'])
            ->map(fn (Generation $generation): array => [
                'id' => $generation->id,
                'uuid' => $generation->uuid,
                'status' => $generation->status->value,
                'prompt' => $generation->prompt,
            ])
            ->values()
            ->all();

        $finished = [];

        if ($knownIds !== []) {
            $finished = Generation::query()
                ->whereBelongsTo($user)
                ->whereIn('id', $knownIds)
                ->whereIn('status', [
                    GenerationStatus::Succeeded,
                    GenerationStatus::Failed,
                ])
                ->get(['id', 'uuid', 'status', 'prompt'])
                ->map(fn (Generation $generation): array => [
                    'id' => $generation->id,
                    'uuid' => $generation->uuid,
                    'status' => $generation->status->value,
                    'prompt' => $generation->prompt,
                ])
                ->values()
                ->all();
        }

        return response()->json([
            'pending' => $pending,
            'finished' => $finished,
        ]);
    }

    public function create(PricingCatalog $pricingCatalog): Response
    {
        return Inertia::render('generations/Create', [
            'pricing' => $pricingCatalog->forFrontend(),
            'sizes' => collect(GenerationSize::cases())->map(fn (GenerationSize $size): array => [
                'value' => $size->value,
                'label' => $size->label(),
            ])->values()->all(),
            'qualities' => collect(GenerationQuality::cases())->map(fn (GenerationQuality $quality): array => [
                'value' => $quality->value,
                'label' => $quality->label(),
            ])->values()->all(),
            'defaults' => [
                'size' => GenerationSize::Square->value,
                'quality' => GenerationQuality::Medium->value,
            ],
        ]);
    }

    public function store(StoreGenerationRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        $createGeneration->handle($request->user(), $request->generationData());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Generation queued. Status updates live on this page.',
        ]);

        return to_route('generations.index');
    }
}
