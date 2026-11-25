<script setup lang="ts">
import { Head, setLayoutProps, usePoll } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, ImageOff } from '@lucide/vue';
import { computed, watch, watchEffect } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/generations';

type GenerationDetail = {
    id: number;
    uuid: string;
    pixelforge_id: string | null;
    user_id: number;
    status: 'queued' | 'processing' | 'succeeded' | 'failed';
    status_label: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimated_cost_usd: string;
    actual_cost_usd: string | null;
    image_url: string | null;
    image_url_expires_at: string | null;
    usage: {
        input_text_tokens?: number;
        input_image_tokens?: number;
        output_tokens?: number;
        reasoning_tokens?: number;
        total_tokens?: number;
    } | null;
    error: { code?: string; message?: string } | null;
    created_at: string | null;
    completed_at: string | null;
};

const props = defineProps<{
    generation: GenerationDetail;
    hasPending: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'History',
                href: index.url(),
            },
        ],
    },
});

const { copy, copied } = useClipboard();

const displayId = computed(
    () => props.generation.pixelforge_id ?? props.generation.uuid,
);

const isImageExpired = computed(() => {
    if (!props.generation.image_url_expires_at) {
        return false;
    }

    return new Date(props.generation.image_url_expires_at).getTime() <= Date.now();
});

const breadcrumbTitle = computed(() => {
    const id = displayId.value;

    if (id.length <= 24) {
        return id;
    }

    return `${id.slice(0, 12)}…${id.slice(-6)}`;
});

watchEffect(() => {
    setLayoutProps({
        breadcrumbs: [
            {
                title: 'History',
                href: index.url(),
            },
            {
                title: breadcrumbTitle.value,
                href: show.url(props.generation.uuid),
            },
        ],
    });
});

const title = computed(() => {
    const firstLine = props.generation.prompt.split('\n')[0]?.trim() ?? '';
    const words = firstLine.split(/\s+/).slice(0, 4).join(' ');

    return words.length > 36 ? `${words.slice(0, 36)}…` : words || 'Untitled';
});

const usageRows = computed(() => {
    const usage = props.generation.usage;

    if (!usage) {
        return [];
    }

    return [
        { label: 'Input text tokens', value: usage.input_text_tokens },
        { label: 'Input image tokens', value: usage.input_image_tokens },
        { label: 'Output tokens', value: usage.output_tokens },
        { label: 'Reasoning tokens', value: usage.reasoning_tokens },
    ].filter((row) => row.value !== undefined && row.value !== null);
});

const totalTokens = computed(() => {
    const usage = props.generation.usage;

    if (!usage) {
        return null;
    }

    if (usage.total_tokens !== undefined && usage.total_tokens !== null) {
        return usage.total_tokens;
    }

    return usageRows.value.reduce(
        (sum, row) => sum + Number(row.value ?? 0),
        0,
    );
});

const { stop, start } = usePoll(
    3000,
    {
        only: ['generation', 'hasPending'],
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

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit',
    });
}

function formatCount(value: number | undefined | null): string {
    if (value === undefined || value === null) {
        return '—';
    }

    return new Intl.NumberFormat().format(value);
}

function formatUsd(amount: string | null): string {
    if (amount === null) {
        return '—';
    }

    const value = Number(amount);

    if (Number.isNaN(value)) {
        return amount;
    }

    if (value === 0) {
        return '$0.00';
    }

    if (value < 0.01) {
        return `$${value.toFixed(6)}`;
    }

    return `$${value.toFixed(4)}`;
}

function statusClass(status: GenerationDetail['status']): string {
    switch (status) {
        case 'succeeded':
            return 'border-transparent bg-emerald-600 text-white';
        case 'failed':
            return 'border-transparent bg-red-900 text-red-100';
        case 'processing':
            return 'border-transparent bg-amber-600 text-white';
        default:
            return 'border-transparent bg-zinc-600 text-white';
    }
}

function copyId(): void {
    copy(displayId.value);
}
</script>

<template>
    <Head :title="displayId" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="font-mono text-sm sm:text-base">
                {{ displayId }}
            </h1>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-8"
                :aria-label="copied ? 'Copied' : 'Copy ID'"
                @click="copyId"
            >
                <Check v-if="copied" class="size-4" />
                <Copy v-else class="size-4" />
            </Button>
            <Badge
                :class="statusClass(generation.status)"
                class="capitalize"
            >
                {{ generation.status }}
            </Badge>
            <Badge
                v-if="isImageExpired"
                class="border-transparent bg-amber-600/20 text-amber-800 capitalize dark:bg-amber-700 dark:text-amber-50"
            >
                expired
            </Badge>
        </div>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
            <div
                class="flex min-h-72 items-center justify-center overflow-hidden rounded-xl border bg-muted/40 p-4 sm:p-6"
            >
                <a
                    v-if="generation.image_url"
                    :href="generation.image_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="max-h-[70vh] max-w-full overflow-hidden rounded-lg shadow-sm outline-none ring-offset-background transition hover:opacity-95 focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-label="`Open image for ${title} in a new tab`"
                >
                    <img
                        :src="generation.image_url"
                        :alt="generation.prompt"
                        class="max-h-[70vh] w-auto max-w-full object-contain"
                    />
                </a>
                <div
                    v-else
                    class="flex flex-col items-center gap-3 text-muted-foreground"
                >
                    <ImageOff class="size-12 opacity-50" />
                    <p class="text-sm">
                        {{
                            generation.status === 'failed'
                                ? 'No image produced'
                                : 'Waiting for image…'
                        }}
                    </p>
                </div>
            </div>

            <div class="space-y-6 text-sm">
                <div class="space-y-1">
                    <p class="text-muted-foreground">Prompt</p>
                    <p class="whitespace-pre-wrap break-words">
                        {{ generation.prompt }}
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1">
                        <p class="text-muted-foreground">Size</p>
                        <p>{{ generation.size }}</p>
                    </div>
                    <div class="space-y-1">
                        <p class="text-muted-foreground">Quality</p>
                        <p>{{ generation.quality }}</p>
                    </div>
                    <div class="space-y-1">
                        <p class="text-muted-foreground">Estimated cost</p>
                        <p>{{ formatUsd(generation.estimated_cost_usd) }}</p>
                    </div>
                    <div class="space-y-1">
                        <p class="text-muted-foreground">Actual cost</p>
                        <p>{{ formatUsd(generation.actual_cost_usd) }}</p>
                    </div>
                    <div class="space-y-1">
                        <p class="text-muted-foreground">Created</p>
                        <p>{{ formatDate(generation.created_at) }}</p>
                    </div>
                    <div class="space-y-1">
                        <p class="text-muted-foreground">Completed</p>
                        <p>{{ formatDate(generation.completed_at) }}</p>
                    </div>
                </div>

                <div
                    v-if="generation.reference_images?.length"
                    class="space-y-2 text-xs"
                >
                    <p class="text-muted-foreground">
                        Reference image{{
                            generation.reference_images.length > 1 ? 's' : ''
                        }}
                    </p>
                    <ul class="list-disc space-y-1.5 pl-5">
                        <li
                            v-for="(url, i) in generation.reference_images"
                            :key="`${i}-${url}`"
                        >
                            <a
                                :href="url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="break-all text-foreground underline-offset-4 hover:underline"
                            >
                                {{ url }}
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="space-y-3">
                    <p class="font-medium">Metadata</p>
                    <div class="flex justify-between gap-4">
                        <span class="text-muted-foreground">local_uuid</span>
                        <span class="truncate font-mono text-xs">
                            {{ generation.uuid }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-4">
                        <span class="text-muted-foreground">user_id</span>
                        <span>{{ generation.user_id }}</span>
                    </div>
                </div>

                <div
                    v-if="generation.error?.message"
                    class="rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-destructive"
                >
                    {{ generation.error.message }}
                </div>

                <div v-if="usageRows.length > 0" class="space-y-3">
                    <p class="font-medium">Token usage</p>
                    <div>
                        <div
                            v-for="row in usageRows"
                            :key="row.label"
                            class="flex justify-between gap-4 border-b py-2"
                        >
                            <span class="text-muted-foreground">{{
                                row.label
                            }}</span>
                            <span>{{ formatCount(row.value) }}</span>
                        </div>
                        <div
                            class="flex justify-between gap-4 border-b py-2 font-semibold"
                        >
                            <span>Total</span>
                            <span>{{ formatCount(totalTokens) }}</span>
                        </div>
                    </div>
                </div>

                <div
                    v-if="generation.image_url_expires_at"
                    class="flex justify-between gap-4 pt-1"
                    :class="
                        isImageExpired
                            ? 'text-destructive'
                            : 'text-muted-foreground'
                    "
                >
                    <span>
                        {{
                            isImageExpired
                                ? 'Image URL expired'
                                : 'Image URL expires'
                        }}
                    </span>
                    <span
                        :class="isImageExpired ? '' : 'text-foreground'"
                    >
                        {{ formatDate(generation.image_url_expires_at) }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
