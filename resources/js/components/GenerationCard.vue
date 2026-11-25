<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ImageOff } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';

export type GenerationCardItem = {
    id: number;
    uuid: string;
    status: 'queued' | 'processing' | 'succeeded' | 'failed';
    prompt: string;
    size: string;
    quality: string;
    image_url: string | null;
    image_url_expires_at?: string | null;
    created_at: string | null;
};

const props = defineProps<{
    generation: GenerationCardItem;
    href?: string;
}>();

const isImageExpired = computed(() => {
    if (!props.generation.image_url_expires_at) {
        return false;
    }

    return (
        new Date(props.generation.image_url_expires_at).getTime() <= Date.now()
    );
});

function titleFromPrompt(prompt: string): string {
    const firstLine = prompt.split('\n')[0]?.trim() ?? '';
    const words = firstLine.split(/\s+/).slice(0, 4).join(' ');

    return words.length > 36 ? `${words.slice(0, 36)}…` : words || 'Untitled';
}

function relativeTime(value: string | null): string {
    if (!value) {
        return '';
    }

    const then = new Date(value).getTime();
    const seconds = Math.round((Date.now() - then) / 1000);

    if (seconds < 45) {
        return 'just now';
    }

    if (seconds < 90) {
        return '1 minute ago';
    }

    if (seconds < 3600) {
        return `${Math.round(seconds / 60)} minutes ago`;
    }

    if (seconds < 5400) {
        return '1 hour ago';
    }

    if (seconds < 86400) {
        return `${Math.round(seconds / 3600)} hours ago`;
    }

    if (seconds < 129600) {
        return '1 day ago';
    }

    return `${Math.round(seconds / 86400)} days ago`;
}

function statusClass(status: GenerationCardItem['status']): string {
    switch (status) {
        case 'succeeded':
            return 'border-transparent bg-emerald-600/20 text-emerald-700 dark:bg-emerald-600 dark:text-white';
        case 'failed':
            return 'border-transparent bg-red-900/80 text-red-100';
        case 'processing':
            return 'border-transparent bg-amber-600/20 text-amber-800 dark:bg-amber-600 dark:text-white';
        default:
            return 'border-transparent bg-zinc-600/20 text-zinc-700 dark:bg-zinc-600 dark:text-white';
    }
}

const title = computed(() => titleFromPrompt(props.generation.prompt));
</script>

<template>
    <component
        :is="href ? Link : 'article'"
        v-bind="href ? { href } : {}"
        class="block overflow-hidden rounded-xl border bg-card transition-colors"
        :class="href ? 'hover:border-foreground/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring' : ''"
    >
        <div class="aspect-4/3 bg-muted">
            <img
                v-if="generation.image_url"
                :src="generation.image_url"
                :alt="generation.prompt"
                class="size-full object-cover"
            />
            <div
                v-else
                class="flex size-full items-center justify-center"
            >
                <ImageOff class="size-10 text-muted-foreground/50" />
            </div>
        </div>

        <div class="space-y-2 border-t px-3 py-3">
            <p class="truncate text-sm font-medium">
                {{ title }}
            </p>
            <div
                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
            >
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
                <span>
                    {{ generation.size }} · {{ generation.quality }} ·
                    {{ relativeTime(generation.created_at) }}
                </span>
            </div>
        </div>
    </component>
</template>
