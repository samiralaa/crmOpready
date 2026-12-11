<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import AppShell from '@/Layouts/AppShell.vue';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';

const props = defineProps<{
    pipeline: { value: string; label: string; color?: string; count: number; amount: number }[];
    forecast: { open_count: number; open_amount: number; weighted: number; won_amount: number };
    reps: { name: string; open_count: number; won_count: number; won_amount: number; lost_count: number }[];
    sources: { source: string; total: number; qualified: number; rate: number }[];
    lost_reasons: { reason: string; total: number }[];
}>();

const page = usePage<SharedProps>();
const t = useT();
const locale = computed(() => page.props.app.locale);

const bars: Record<string, string> = {
    blue: 'bg-blue-500',
    green: 'bg-green-500',
    orange: 'bg-orange-500',
    red: 'bg-red-500',
    purple: 'bg-purple-500',
    gray: 'bg-neutral-400',
};

const maxStage = computed(() => Math.max(1, ...props.pipeline.map((s) => s.amount)));
const maxLost = computed(() => Math.max(1, ...props.lost_reasons.map((r) => r.total)));

const cards = computed(() => [
    { label: t('ui.report.open_this_month'), value: money(props.forecast.open_amount, locale.value), hint: t('ui.report.deals', { n: props.forecast.open_count }) },
    { label: t('ui.report.weighted'), value: money(props.forecast.weighted, locale.value), hint: t('ui.report.weighted_hint') },
    { label: t('ui.report.won_this_month'), value: money(props.forecast.won_amount, locale.value), hint: '' },
]);
</script>

<template>
    <AppShell :title="t('ui.report.title')">
        <div class="space-y-8">
            <section class="grid gap-3 sm:grid-cols-3">
                <div v-for="card in cards" :key="card.label" class="card p-4">
                    <p class="text-neutral-500">{{ card.label }}</p>
                    <p class="mt-3 text-2xl font-semibold tabular-nums" dir="ltr">{{ card.value }}</p>
                    <p v-if="card.hint" class="mt-1 text-xs text-neutral-400">{{ card.hint }}</p>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-base font-semibold">{{ t('ui.report.pipeline') }}</h2>
                <div class="card divide-y divide-neutral-100">
                    <div v-for="stage in pipeline" :key="stage.value" class="flex items-center gap-4 px-4 py-2.5">
                        <span class="w-28 shrink-0">{{ stage.label }}</span>
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-neutral-100">
                            <div class="h-full rounded-full" :class="bars[stage.color ?? 'gray'] ?? bars.gray" :style="{ width: `${(stage.amount / maxStage) * 100}%` }" />
                        </div>
                        <span class="w-16 text-end text-xs text-neutral-500 tabular-nums">{{ t('ui.report.deals', { n: stage.count }) }}</span>
                        <span class="w-28 text-end font-medium tabular-nums" dir="ltr">{{ money(stage.amount, locale) }}</span>
                    </div>
                </div>
            </section>

            <div class="grid gap-8 xl:grid-cols-2">
                <section>
                    <h2 class="mb-3 text-base font-semibold">{{ t('ui.report.reps') }}</h2>
                    <div class="card overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-neutral-50 text-xs text-neutral-500">
                                <tr>
                                    <th class="px-4 py-2 text-start font-medium">{{ t('ui.report.rep') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.open') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.won') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.lost') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.won_amount') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-neutral-100">
                                <tr v-for="rep in reps" :key="rep.name">
                                    <td class="px-4 py-2.5">{{ rep.name }}</td>
                                    <td class="px-4 py-2.5 text-end tabular-nums">{{ rep.open_count }}</td>
                                    <td class="px-4 py-2.5 text-end tabular-nums">{{ rep.won_count }}</td>
                                    <td class="px-4 py-2.5 text-end tabular-nums">{{ rep.lost_count }}</td>
                                    <td class="px-4 py-2.5 text-end font-medium tabular-nums" dir="ltr">{{ money(rep.won_amount, locale) }}</td>
                                </tr>
                                <tr v-if="reps.length === 0">
                                    <td colspan="5" class="px-4 py-6 text-center text-neutral-400">{{ t('ui.report.no_data') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section>
                    <h2 class="mb-3 text-base font-semibold">{{ t('ui.report.sources') }}</h2>
                    <div class="card overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-neutral-50 text-xs text-neutral-500">
                                <tr>
                                    <th class="px-4 py-2 text-start font-medium">{{ t('ui.report.source') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.leads') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.qualified') }}</th>
                                    <th class="px-4 py-2 text-end font-medium">{{ t('ui.report.rate') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-neutral-100">
                                <tr v-for="source in sources" :key="source.source">
                                    <td class="px-4 py-2.5">{{ source.source }}</td>
                                    <td class="px-4 py-2.5 text-end tabular-nums">{{ source.total }}</td>
                                    <td class="px-4 py-2.5 text-end tabular-nums">{{ source.qualified }}</td>
                                    <td class="px-4 py-2.5 text-end font-medium tabular-nums" dir="ltr">{{ source.rate }}%</td>
                                </tr>
                                <tr v-if="sources.length === 0">
                                    <td colspan="4" class="px-4 py-6 text-center text-neutral-400">{{ t('ui.report.no_data') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <section>
                <h2 class="mb-3 text-base font-semibold">{{ t('ui.report.lost_reasons') }}</h2>
                <div class="card divide-y divide-neutral-100">
                    <div v-for="reason in lost_reasons" :key="reason.reason" class="flex items-center gap-4 px-4 py-2.5">
                        <span class="w-48 shrink-0 truncate">{{ reason.reason }}</span>
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-neutral-100">
                            <div class="h-full rounded-full bg-red-400" :style="{ width: `${(reason.total / maxLost) * 100}%` }" />
                        </div>
                        <span class="w-16 text-end tabular-nums">{{ reason.total }}</span>
                    </div>
                    <p v-if="lost_reasons.length === 0" class="px-4 py-6 text-center text-neutral-400">{{ t('ui.report.no_lost') }}</p>
                </div>
            </section>
        </div>
    </AppShell>
</template>
