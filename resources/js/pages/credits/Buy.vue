<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { store } from '@/actions/App/Http/Controllers/CreditController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { create } from '@/routes/credits';

const props = defineProps<{
    packages: number[];
    balance: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Buy credits',
                href: create(),
            },
        ],
    },
});

const page = usePage();
const liveBalance = computed(
    () => (page.props.auth.user?.credit_balance as string | undefined) ?? props.balance,
);

const form = useForm({
    amount: props.packages[0] ?? 10,
});

function formatUsd(amount: string | number): string {
    const value = Number(amount);

    if (Number.isNaN(value)) {
        return String(amount);
    }

    return `$${value.toFixed(2)}`;
}

function buy(amount: number): void {
    form.amount = amount;
    form.post(store.url(), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Buy credits" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            title="Buy credits"
            description="Credits are USD. This is a simulated purchase — no real payment is taken."
        />

        <p class="text-sm text-muted-foreground">
            Current balance:
            <span class="font-medium text-foreground">{{ formatUsd(liveBalance) }}</span>
        </p>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <button
                v-for="amount in packages"
                :key="amount"
                type="button"
                :disabled="form.processing"
                class="rounded-xl border px-4 py-6 text-left transition hover:bg-muted/50 disabled:opacity-50"
                data-test="buy-credits"
                @click="buy(amount)"
            >
                <span class="text-2xl font-semibold tracking-tight">
                    {{ formatUsd(amount) }}
                </span>
                <span class="mt-1 block text-sm text-muted-foreground">
                    Add {{ formatUsd(amount) }} to your balance
                </span>
            </button>
        </div>

        <InputError :message="form.errors.amount" />
    </div>
</template>
