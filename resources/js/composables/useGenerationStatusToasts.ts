import { router, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { watch as watchGenerations } from '@/routes/generations';

type WatchedGeneration = {
    id: number;
    uuid: string;
    status: 'queued' | 'processing' | 'succeeded' | 'failed';
    prompt: string;
};

type WatchResponse = {
    pending: WatchedGeneration[];
    finished: WatchedGeneration[];
};

const POLL_INTERVAL_MS = 3000;

function titleFromPrompt(prompt: string): string {
    const firstLine = prompt.split('\n')[0]?.trim() ?? '';
    const words = firstLine.split(/\s+/).slice(0, 6).join(' ');

    return words.length > 48 ? `${words.slice(0, 48)}…` : words || 'Untitled';
}

export function useGenerationStatusToasts(): void {
    const page = usePage();
    const knownPendingIds = ref<number[]>([]);
    let timer: ReturnType<typeof setInterval> | null = null;
    let inFlight = false;

    function stop(): void {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    }

    function start(): void {
        if (timer !== null) {
            return;
        }

        void tick();
        timer = setInterval(() => {
            void tick();
        }, POLL_INTERVAL_MS);
    }

    async function tick(): Promise<void> {
        if (!page.props.auth.user || inFlight) {
            return;
        }

        inFlight = true;

        try {
            const url = watchGenerations.url({
                query: {
                    ids: knownPendingIds.value,
                },
            });

            const response = await fetch(url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            const data = (await response.json()) as WatchResponse;
            const finished = data.finished ?? [];
            const pending = data.pending ?? [];

            for (const generation of finished) {
                const title = titleFromPrompt(generation.prompt);

                if (generation.status === 'succeeded') {
                    toast.success(`Generation succeeded: ${title}`);
                } else if (generation.status === 'failed') {
                    toast.error(`Generation failed: ${title}`);
                }
            }

            knownPendingIds.value = pending.map((generation) => generation.id);

            if (finished.length > 0) {
                router.reload({
                    only: ['auth', 'hasPendingGenerations'],
                    preserveUrl: true,
                    preserveScroll: true,
                    preserveState: true,
                });
            }

            if (
                knownPendingIds.value.length === 0 &&
                !page.props.hasPendingGenerations
            ) {
                stop();
            }
        } catch {
            // Keep polling; a single failed request should not clear watchers.
        } finally {
            inFlight = false;
        }
    }

    function syncPolling(): void {
        if (!page.props.auth.user) {
            stop();
            knownPendingIds.value = [];

            return;
        }

        if (
            page.props.hasPendingGenerations ||
            knownPendingIds.value.length > 0
        ) {
            start();
        } else {
            stop();
        }
    }

    onMounted(() => {
        syncPolling();
    });

    onUnmounted(() => {
        stop();
    });

    watch(
        () => page.props.hasPendingGenerations,
        () => {
            syncPolling();
        },
    );

    watch(
        () => page.props.auth.user?.id,
        () => {
            knownPendingIds.value = [];
            syncPolling();
        },
    );
}
