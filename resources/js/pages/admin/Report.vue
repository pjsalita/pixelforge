<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { report as adminReport } from '@/routes/admin';

type MoneyRow = {
    credit_spend_usd: string;
    provider_cost_usd: string;
    profit_usd: string;
    generations: number;
};

type DayRow = MoneyRow & {
    date: string;
    pixelforge_usage_usd: string;
    provider_delta_usd: string;
};

type UserRow = MoneyRow & {
    user_id: number;
    name: string;
    email: string;
};

const props = defineProps<{
    filters: { start_date: string; end_date: string };
    report: {
        start_date: string;
        end_date: string;
        days: DayRow[];
        users: UserRow[];
        totals: MoneyRow & {
            pixelforge_usage_usd: string;
            provider_delta_usd: string;
        };
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Admin report',
                href: adminReport(),
            },
        ],
    },
});

const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);

watch(
    () => props.filters,
    (filters) => {
        startDate.value = filters.start_date;
        endDate.value = filters.end_date;
    },
);

function formatUsd(amount: string): string {
    const value = Number(amount);

    if (Number.isNaN(value)) {
        return amount;
    }

    if (Math.abs(value) < 0.01 && value !== 0) {
        return `$${value.toFixed(6)}`;
    }

    return `$${value.toFixed(4)}`;
}

function applyFilters(): void {
    router.get(
        adminReport.url(),
        {
            start_date: startDate.value,
            end_date: endDate.value,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
}
</script>

<template>
    <Head title="Admin report" />

    <div class="flex flex-col gap-8 p-4">
        <Heading
            title="Operator report"
            description="Credit spend (what users paid), provider cost (our records), Pixelforge usage (GET /v1/usage), and profit."
        />

        <form class="flex flex-wrap items-end gap-3" @submit.prevent="applyFilters">
            <div class="grid gap-2">
                <Label for="start_date">Start (UTC)</Label>
                <Input id="start_date" v-model="startDate" type="date" />
            </div>
            <div class="grid gap-2">
                <Label for="end_date">End (UTC)</Label>
                <Input id="end_date" v-model="endDate" type="date" />
            </div>
            <Button type="submit">Apply</Button>
        </form>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Credit spend</p>
                <p class="mt-1 text-xl font-semibold">
                    {{ formatUsd(report.totals.credit_spend_usd) }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Provider cost (ours)</p>
                <p class="mt-1 text-xl font-semibold">
                    {{ formatUsd(report.totals.provider_cost_usd) }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Pixelforge usage</p>
                <p class="mt-1 text-xl font-semibold">
                    {{ formatUsd(report.totals.pixelforge_usage_usd) }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Provider delta</p>
                <p class="mt-1 text-xl font-semibold">
                    {{ formatUsd(report.totals.provider_delta_usd) }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Profit</p>
                <p class="mt-1 text-xl font-semibold">
                    {{ formatUsd(report.totals.profit_usd) }}
                </p>
            </div>
        </section>

        <section class="space-y-3">
            <h3 class="font-medium">By day</h3>
            <div class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Date</th>
                            <th class="px-3 py-2 font-medium">Gens</th>
                            <th class="px-3 py-2 font-medium">Credit spend</th>
                            <th class="px-3 py-2 font-medium">Provider (ours)</th>
                            <th class="px-3 py-2 font-medium">Pixelforge</th>
                            <th class="px-3 py-2 font-medium">Delta</th>
                            <th class="px-3 py-2 font-medium">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="day in report.days"
                            :key="day.date"
                            class="border-b last:border-0"
                        >
                            <td class="px-3 py-2">{{ day.date }}</td>
                            <td class="px-3 py-2">{{ day.generations }}</td>
                            <td class="px-3 py-2">{{ formatUsd(day.credit_spend_usd) }}</td>
                            <td class="px-3 py-2">{{ formatUsd(day.provider_cost_usd) }}</td>
                            <td class="px-3 py-2">{{ formatUsd(day.pixelforge_usage_usd) }}</td>
                            <td class="px-3 py-2">{{ formatUsd(day.provider_delta_usd) }}</td>
                            <td class="px-3 py-2">{{ formatUsd(day.profit_usd) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3">
            <h3 class="font-medium">By user</h3>
            <div
                v-if="report.users.length === 0"
                class="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
            >
                No succeeded generations in this range.
            </div>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b bg-muted/40 text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">User</th>
                            <th class="px-3 py-2 font-medium">Gens</th>
                            <th class="px-3 py-2 font-medium">Credit spend</th>
                            <th class="px-3 py-2 font-medium">Provider cost</th>
                            <th class="px-3 py-2 font-medium">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="user in report.users"
                            :key="user.user_id"
                            class="border-b last:border-0"
                        >
                            <td class="px-3 py-2">
                                <div>{{ user.name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ user.email }}
                                </div>
                            </td>
                            <td class="px-3 py-2">{{ user.generations }}</td>
                            <td class="px-3 py-2">{{ formatUsd(user.credit_spend_usd) }}</td>
                            <td class="px-3 py-2">{{ formatUsd(user.provider_cost_usd) }}</td>
                            <td class="px-3 py-2">{{ formatUsd(user.profit_usd) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
