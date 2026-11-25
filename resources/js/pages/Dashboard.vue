<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ArrowRight, ImagePlus } from '@lucide/vue';
import { watch } from 'vue';
import GenerationCard from '@/components/GenerationCard.vue';
import { Button } from '@/components/ui/button';
import { create as createGeneration, index as generationsIndex, show as showGeneration } from '@/routes/generations';
import { dashboard } from '@/routes';

type GenerationItem = {
    id: number;
    uuid: string;
    status: 'queued' | 'processing' | 'succeeded' | 'failed';
    status_label: string;
    prompt: string;
    size: string;
    quality: string;
    image_url: string | null;
    created_at: string | null;
};

const props = defineProps<{
    stats: {
        billed_today_usd: string;
        billed_last_30_days_usd: string;
        generations_last_30_days: number;
        failed_last_30_days: number;
        in_progress: number;
    };
    recentGenerations: GenerationItem[];
    hasPending: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const { stop, start } = usePoll(
    3000,
    {
        only: ['stats', 'recentGenerations', 'hasPending'],
    },
    {
        autoStart: false,
        keepAlive: true,
    },
);

watch(
    () => props.hasPending,
    (pending) => {
        if (pending) {
            start();
        } else {
            stop();
        }
    },
    { immediate: true },
);

function formatUsd(amount: string): string {
    const value = Number(amount);

    if (Number.isNaN(value)) {
        return amount;
    }

    if (value === 0) {
        return '$0';
    }

    const formatted = value.toFixed(6).replace(/\.?0+$/, '');

    return `$${formatted}`;
}
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-8 p-4">
        <div
            class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
        >
            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Billed today (UTC)</p>
                <p class="mt-2 text-2xl font-semibold tracking-tight">
                    {{ formatUsd(stats.billed_today_usd) }}
                </p>
            </div>

            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">Billed, last 30 days</p>
                <p class="mt-2 text-2xl font-semibold tracking-tight">
                    {{ formatUsd(stats.billed_last_30_days_usd) }}
                </p>
            </div>

            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">
                    Generations, last 30 days
                </p>
                <p class="mt-2 text-2xl font-semibold tracking-tight">
                    {{ stats.generations_last_30_days }}
                </p>
                <p
                    v-if="stats.failed_last_30_days > 0"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{ stats.failed_last_30_days }} failed (not billed)
                </p>
            </div>

            <div class="rounded-xl border bg-card p-4">
                <p class="text-sm text-muted-foreground">In progress</p>
                <p class="mt-2 text-2xl font-semibold tracking-tight">
                    {{ stats.in_progress }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Queued or processing right now
                </p>
            </div>
        </div>

        <section class="space-y-4">
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
            >
                <div>
                    <h2 class="text-lg font-semibold tracking-tight">
                        Recent generations
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        The latest image requests from your account
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <Button variant="outline" size="sm" as-child>
                        <Link :href="createGeneration()">
                            <ImagePlus class="size-4" />
                            Generate
                        </Link>
                    </Button>
                    <Link
                        :href="generationsIndex()"
                        class="inline-flex items-center gap-1 text-sm text-muted-foreground transition-colors hover:text-foreground"
                    >
                        View all
                        <ArrowRight class="size-4" />
                    </Link>
                </div>
            </div>

            <div
                v-if="recentGenerations.length === 0"
                class="rounded-xl border border-dashed px-6 py-16 text-center"
            >
                <p class="text-muted-foreground">No generations yet.</p>
                <Button class="mt-4" as-child>
                    <Link :href="createGeneration()">
                        Create your first image
                    </Link>
                </Button>
            </div>

            <div
                v-else
                class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
            >
                <GenerationCard
                    v-for="generation in recentGenerations"
                    :key="generation.id"
                    :generation="generation"
                    :href="showGeneration.url(generation.uuid)"
                />
            </div>
        </section>
    </div>
</template>
