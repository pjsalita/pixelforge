<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ImagePlus } from '@lucide/vue';
import { computed, watch } from 'vue';
import GenerationCard from '@/components/GenerationCard.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/generations';

type GenerationItem = {
    id: number;
    uuid: string;
    status: 'queued' | 'processing' | 'succeeded' | 'failed';
    status_label: string;
    prompt: string;
    size: string;
    quality: string;
    estimated_cost_usd: string;
    actual_cost_usd: string | null;
    image_url: string | null;
    image_url_expires_at: string | null;
    error: { code?: string; message?: string } | null;
    created_at: string | null;
    completed_at: string | null;
};

type PaginatedGenerations = {
    data: GenerationItem[];
    links: { url: string | null; label: string; active: boolean }[];
};

type StatusFilter = 'queued' | 'processing' | 'succeeded' | 'failed' | null;

const props = defineProps<{
    generations: PaginatedGenerations;
    hasPending: boolean;
    filters: {
        status: StatusFilter;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'History',
                href: index(),
            },
        ],
    },
});

const tabs: { value: StatusFilter; label: string }[] = [
    { value: null, label: 'All' },
    { value: 'queued', label: 'Queued' },
    { value: 'processing', label: 'Processing' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
];

const emptyMessage = computed(() => {
    if (props.filters.status === null) {
        return 'No generations yet.';
    }

    return `No ${props.filters.status} generations.`;
});

const { stop, start } = usePoll(
    3000,
    {
        only: ['generations', 'hasPending', 'filters'],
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

function tabHref(status: StatusFilter): string {
    if (status === null) {
        return index.url();
    }

    return index.url({ query: { status } });
}

function isActiveTab(status: StatusFilter): boolean {
    return props.filters.status === status;
}
</script>

<template>
    <Head title="Generation history" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <Heading
                title="Generation history"
                description="Filter by status. Queued and processing jobs update live."
            />
            <Button as-child>
                <Link :href="create()">
                    <ImagePlus class="size-4" />
                    New generation
                </Link>
            </Button>
        </div>

        <div class="flex flex-wrap gap-2">
            <Link
                v-for="tab in tabs"
                :key="tab.label"
                :href="tabHref(tab.value)"
                preserve-scroll
                class="rounded-full border px-3.5 py-1.5 text-sm transition-colors"
                :class="
                    isActiveTab(tab.value)
                        ? 'border-foreground bg-foreground text-background'
                        : 'border-border text-muted-foreground hover:border-foreground/40 hover:text-foreground'
                "
            >
                {{ tab.label }}
            </Link>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="rounded-xl border border-dashed px-6 py-16 text-center"
        >
            <p class="text-muted-foreground">{{ emptyMessage }}</p>
            <Button
                v-if="filters.status === null"
                class="mt-4"
                as-child
            >
                <Link :href="create()">Create your first image</Link>
            </Button>
        </div>

        <div
            v-else
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <GenerationCard
                v-for="generation in generations.data"
                :key="generation.id"
                :generation="generation"
                :href="show.url(generation.uuid)"
            />
        </div>

        <nav
            v-if="generations.links.length > 3"
            class="flex flex-wrap gap-2"
        >
            <template v-for="(link, i) in generations.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    class="rounded-md border px-3 py-1 text-sm"
                    :class="
                        link.active
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-muted'
                    "
                    v-html="link.label"
                />
                <span
                    v-else
                    class="rounded-md border px-3 py-1 text-sm text-muted-foreground"
                    v-html="link.label"
                />
            </template>
        </nav>
    </div>
</template>
