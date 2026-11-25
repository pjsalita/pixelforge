<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { store } from '@/actions/App/Http/Controllers/GenerationController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create as buyCredits } from '@/routes/credits';
import { create as createGeneration } from '@/routes/generations';

type Pricing = {
    rates: {
        input_text_tokens: string;
        input_image_tokens: string;
        output_tokens: string;
        reasoning_tokens: string;
    };
    markup_rate: string;
    tokens: {
        characters_per_text_token: number;
        text_token_variance: number;
        per_reference_image: number;
        output: Record<string, Record<string, number>>;
        reasoning: Record<string, { min: number; max: number }>;
    };
};

type Option = { value: string; label: string };

const props = defineProps<{
    pricing: Pricing;
    sizes: Option[];
    qualities: Option[];
    defaults: { size: string; quality: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Generate',
                href: createGeneration(),
            },
        ],
    },
});

const page = usePage();
const creditBalance = computed(() =>
    Number(page.props.auth.user?.credit_balance ?? 0),
);

const referenceUrlDraft = ref('');

const form = useForm({
    prompt: '',
    size: props.defaults.size,
    quality: props.defaults.quality,
    reference_images: [] as string[],
});

function costForTokens(tokens: number, ratePerMillion: string): number {
    return (tokens / 1_000_000) * Number(ratePerMillion);
}

const estimate = computed(() => {
    const charsPerToken = props.pricing.tokens.characters_per_text_token || 4;
    const textTokens = Math.ceil(
        Array.from(form.prompt).length / charsPerToken,
    );
    const imageTokens =
        form.reference_images.length *
        props.pricing.tokens.per_reference_image;
    const outputTokens =
        props.pricing.tokens.output[form.quality]?.[form.size] ?? 0;
    const reasoningRange = props.pricing.tokens.reasoning[form.quality] ?? {
        min: 0,
        max: 0,
    };
    const reasoningTokens = Math.floor(
        (reasoningRange.min + reasoningRange.max) / 2,
    );

    const provider =
        costForTokens(textTokens, props.pricing.rates.input_text_tokens) +
        costForTokens(imageTokens, props.pricing.rates.input_image_tokens) +
        costForTokens(outputTokens, props.pricing.rates.output_tokens) +
        costForTokens(reasoningTokens, props.pricing.rates.reasoning_tokens);

    const customer = provider * (1 + Number(props.pricing.markup_rate));

    return {
        textTokens,
        imageTokens,
        outputTokens,
        reasoningTokens,
        provider,
        customer,
        canAfford: creditBalance.value >= customer,
    };
});

function formatUsd(amount: number): string {
    if (amount < 0.01) {
        return `$${amount.toFixed(6)}`;
    }

    return `$${amount.toFixed(4)}`;
}

function addReferenceUrl(): void {
    const url = referenceUrlDraft.value.trim();

    if (!url || form.reference_images.length >= 4) {
        return;
    }

    if (form.reference_images.includes(url)) {
        referenceUrlDraft.value = '';
        return;
    }

    form.reference_images = [...form.reference_images, url];
    referenceUrlDraft.value = '';
}

function removeReferenceUrl(url: string): void {
    form.reference_images = form.reference_images.filter(
        (item) => item !== url,
    );
}

watch(
    () => form.reference_images.length,
    () => {
        if (form.reference_images.length >= 4) {
            referenceUrlDraft.value = '';
        }
    },
);

function submit(): void {
    form.post(store.url(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Generate image" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            title="Generate an image"
            description="Describe what you want. Pricing is Pixelforge cost plus 25%, with reasoning tokens estimated until the job finishes."
        />

        <form class="grid gap-8 lg:grid-cols-[1.4fr_0.8fr]" @submit.prevent="submit">
            <div class="space-y-6">
                <div class="grid gap-2">
                    <Label for="prompt">Prompt</Label>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="6"
                        maxlength="4000"
                        required
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        class="border-input placeholder:text-muted-foreground dark:bg-input/30 focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] md:text-sm"
                    />
                    <div class="flex justify-between text-xs text-muted-foreground">
                        <span>Up to 4,000 characters</span>
                        <span>{{ Array.from(form.prompt).length }} / 4000</span>
                    </div>
                    <InputError :message="form.errors.prompt" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="size">Size</Label>
                        <select
                            id="size"
                            v-model="form.size"
                            class="border-input dark:bg-input/30 focus-visible:border-ring focus-visible:ring-ring/50 h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:ring-[3px]"
                        >
                            <option
                                v-for="size in sizes"
                                :key="size.value"
                                :value="size.value"
                            >
                                {{ size.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.size" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="quality">Quality</Label>
                        <select
                            id="quality"
                            v-model="form.quality"
                            class="border-input dark:bg-input/30 focus-visible:border-ring focus-visible:ring-ring/50 h-9 w-full rounded-md border bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:ring-[3px]"
                        >
                            <option
                                v-for="quality in qualities"
                                :key="quality.value"
                                :value="quality.value"
                            >
                                {{ quality.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.quality" />
                    </div>
                </div>

                <div class="grid max-w-md gap-2">
                    <Label for="reference_url">Reference image URLs</Label>
                    <p class="text-sm text-muted-foreground">
                        Optional. Up to 4 http(s) URLs. Each adds a fixed image-token cost.
                    </p>
                    <div class="flex min-w-0 gap-2">
                        <Input
                            id="reference_url"
                            v-model="referenceUrlDraft"
                            type="url"
                            class="min-w-0"
                            placeholder="https://example.com/style.png"
                            :disabled="form.reference_images.length >= 4"
                            @keydown.enter.prevent="addReferenceUrl"
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            class="shrink-0"
                            :disabled="
                                !referenceUrlDraft.trim() ||
                                form.reference_images.length >= 4
                            "
                            @click="addReferenceUrl"
                        >
                            Add
                        </Button>
                    </div>
                    <InputError :message="form.errors.reference_images" />
                    <InputError
                        v-for="(message, key) in form.errors"
                        :key="key"
                        :message="
                            String(key).startsWith('reference_images.')
                                ? String(message)
                                : undefined
                        "
                    />
                    <ul v-if="form.reference_images.length" class="min-w-0 space-y-2">
                        <li
                            v-for="url in form.reference_images"
                            :key="url"
                            class="flex min-w-0 items-center justify-between gap-3 rounded-md border px-3 py-2 text-sm"
                        >
                            <span class="min-w-0 truncate" :title="url">{{
                                url
                            }}</span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="shrink-0"
                                @click="removeReferenceUrl(url)"
                            >
                                Remove
                            </Button>
                        </li>
                    </ul>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <Button
                        type="submit"
                        :disabled="
                            form.processing ||
                            !form.prompt.trim() ||
                            !estimate.canAfford
                        "
                        data-test="generate-submit"
                    >
                        <ImagePlus class="size-4" />
                        {{ form.processing ? 'Submitting…' : 'Generate' }}
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="buyCredits()">Buy credits</Link>
                    </Button>
                </div>
                <p
                    v-if="!estimate.canAfford"
                    class="text-sm text-destructive"
                >
                    Insufficient credits for this estimate. Buy credits to continue.
                </p>
            </div>

            <aside class="h-fit space-y-4 rounded-xl border p-5">
                <div>
                    <h3 class="font-medium">Estimated cost</h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Final cost is known after success. Failures cost nothing.
                    </p>
                </div>

                <p class="text-3xl font-semibold tracking-tight">
                    {{ formatUsd(estimate.customer) }}
                </p>
                <p class="text-sm text-muted-foreground">
                    Balance {{ formatUsd(creditBalance) }} · includes 25% markup on
                    ~{{ formatUsd(estimate.provider) }} provider cost
                </p>

                <dl class="space-y-2 border-t pt-4 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Text tokens</dt>
                        <dd>{{ estimate.textTokens }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Image tokens</dt>
                        <dd>{{ estimate.imageTokens }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Output tokens</dt>
                        <dd>{{ estimate.outputTokens }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted-foreground">Reasoning (est.)</dt>
                        <dd>{{ estimate.reasoningTokens }}</dd>
                    </div>
                </dl>
            </aside>
        </form>
    </div>
</template>
