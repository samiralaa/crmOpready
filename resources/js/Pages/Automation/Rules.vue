<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Icon from '@/Components/Icon.vue';
import Indicator from '@/Components/Indicator.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { fullDate, timeAgo } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { SharedProps, TriggerType } from '@/types';

defineProps<{
    rules: {
        id: number;
        name: string;
        is_active: boolean;
        doctype: string | null;
        trigger: TriggerType;
        trigger_value: string | null;
        actions: string[];
        run_count: number;
        last_run_at: string | null;
    }[];
    runs: { id: number; rule: string | null; status: 'done' | 'failed' | 'skipped'; message: string | null; url: string | null; at: string }[];
}>();

const page = usePage<SharedProps>();
const t = useT();
const locale = computed(() => page.props.app.locale);

function when(rule: { doctype: string | null; trigger: TriggerType; trigger_value: string | null }): string {
    if (rule.trigger === 'whatsapp_received') {
        return rule.trigger_value === 'new' ? t('ui.automation.when_whatsapp_new') : t('ui.automation.when_whatsapp');
    }

    return t(`ui.automation.when_${rule.trigger}`, { doctype: rule.doctype ?? '' });
}

function toggle(id: number): void {
    router.post(`/app/settings/automation/${id}/toggle`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppShell :title="t('ui.automation.title')">
        <template #actions>
            <Link href="/app/settings/automation/new" class="btn-primary">
                <Icon name="plus" :size="14" />
                {{ t('ui.automation.add') }}
            </Link>
        </template>

        <div class="space-y-6">
            <div class="card overflow-hidden">
                <div class="flex h-10 items-center gap-4 border-b border-neutral-200 bg-neutral-50 px-4 text-xs text-neutral-500">
                    <span class="flex-[3]">{{ t('ui.automation.rule') }}</span>
                    <span class="hidden flex-[2] md:block">{{ t('ui.automation.actions') }}</span>
                    <span class="hidden w-28 text-end lg:block">{{ t('ui.automation.runs') }}</span>
                    <span class="w-14 text-end">{{ t('ui.automation.active') }}</span>
                </div>
                <div v-for="rule in rules" :key="rule.id" class="flex min-h-14 items-center gap-4 border-b border-neutral-100 px-4 py-2 last:border-b-0 hover:bg-neutral-50">
                    <Link :href="`/app/settings/automation/${rule.id}`" class="flex min-w-0 flex-[3] items-center gap-3">
                        <span class="grid size-8 shrink-0 place-items-center rounded-md" :class="rule.is_active ? 'bg-amber-50 text-amber-600' : 'bg-neutral-100 text-neutral-400'">
                            <Icon :name="rule.trigger === 'whatsapp_received' ? 'whatsapp' : 'zap'" :size="16" />
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate font-medium" :class="rule.is_active ? '' : 'text-neutral-500'">{{ rule.name }}</span>
                            <span class="block truncate text-xs text-neutral-500">{{ when(rule) }}</span>
                        </span>
                    </Link>
                    <span class="hidden flex-[2] flex-wrap gap-1 md:flex">
                        <span v-for="(action, index) in rule.actions" :key="index" class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs">{{ t(`ui.automation.action_${action}`) }}</span>
                    </span>
                    <span class="hidden w-28 text-end text-xs text-neutral-500 lg:block" :title="fullDate(rule.last_run_at, locale)">
                        {{ rule.run_count }}
                        <span v-if="rule.last_run_at" class="block text-[11px] text-neutral-400">{{ timeAgo(rule.last_run_at, locale) }}</span>
                    </span>
                    <span class="flex w-14 justify-end">
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="rule.is_active"
                            class="relative h-5 w-9 rounded-full transition-colors"
                            :class="rule.is_active ? 'bg-neutral-900' : 'bg-neutral-300'"
                            @click="toggle(rule.id)"
                        >
                            <span class="absolute top-0.5 size-4 rounded-full bg-white shadow transition-all" :class="rule.is_active ? 'start-[18px]' : 'start-0.5'" />
                        </button>
                    </span>
                </div>
                <p v-if="rules.length === 0" class="px-4 py-10 text-center text-neutral-400">{{ t('ui.automation.empty') }}</p>
            </div>

            <div class="card overflow-hidden">
                <h2 class="border-b border-neutral-200 px-4 py-3 font-semibold">{{ t('ui.automation.log') }}</h2>
                <component
                    :is="run.url ? Link : 'div'"
                    v-for="run in runs"
                    :key="run.id"
                    :href="run.url ?? undefined"
                    class="flex items-center gap-4 border-b border-neutral-100 px-4 py-2.5 last:border-b-0"
                    :class="run.url ? 'hover:bg-neutral-50' : ''"
                >
                    <Indicator :label="t(`ui.automation.status_${run.status}`)" :color="run.status === 'done' ? 'green' : run.status === 'failed' ? 'red' : 'gray'" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium">{{ run.rule }}</span>
                        <span class="block truncate text-xs text-neutral-500">{{ run.message }}</span>
                    </span>
                    <span class="shrink-0 text-xs text-neutral-400" :title="fullDate(run.at, locale)">{{ timeAgo(run.at, locale) }}</span>
                </component>
                <p v-if="runs.length === 0" class="px-4 py-8 text-center text-neutral-400">{{ t('ui.automation.no_runs') }}</p>
            </div>
        </div>
    </AppShell>
</template>
