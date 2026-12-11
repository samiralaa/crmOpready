<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Icon from '@/Components/Icon.vue';
import Indicator from '@/Components/Indicator.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';

interface NumberCard {
    label: string;
    count: number;
    href: string;
    color: string | null;
    breakdown: { value: string; label: string; color: string | null; count: number; href: string }[];
}

interface Shortcut {
    label: string;
    href: string;
    icon: string;
    pill: { count: number; label: string; color: string | null; href: string } | null;
}

interface LinkCard {
    label: string;
    icon: string;
    href: string;
    links: { label: string; href: string; count?: number }[];
}

const props = defineProps<{
    workspace: { key: string; label: string; icon: string } | null;
    number_cards: NumberCard[];
    shortcuts: Shortcut[];
    link_cards: LinkCard[];
}>();

const page = usePage<SharedProps>();
const t = useT();

const title = computed(() => props.workspace?.label ?? t('ui.nav.home'));
const isEmpty = computed(() => props.number_cards.length === 0 && props.link_cards.length === 0);

const accent: Record<string, string> = {
    blue: 'bg-blue-500',
    green: 'bg-green-500',
    orange: 'bg-orange-500',
    red: 'bg-red-500',
    yellow: 'bg-yellow-500',
    purple: 'bg-purple-500',
    gray: 'bg-neutral-400',
};
</script>

<template>
    <AppShell :title="title">
        <p v-if="!workspace" class="-mt-2 mb-6 text-neutral-500">{{ t('ui.home.welcome', { name: page.props.auth.user?.name ?? '' }) }}</p>

        <div v-if="isEmpty" class="card grid place-items-center gap-2 px-6 py-16 text-center text-neutral-500">
            <Icon name="inbox" :size="28" class="text-neutral-300" />
            {{ t('ui.home.empty') }}
        </div>

        <div v-else class="space-y-8">
            <!-- Number cards -->
            <section v-if="number_cards.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="card in number_cards" :key="card.href + card.label" class="card p-4 transition hover:border-neutral-300 hover:shadow-sm">
                    <Link :href="card.href" class="block">
                        <p class="flex items-center gap-2 text-neutral-500">
                            <span v-if="card.color" class="size-2 rounded-full" :class="accent[card.color] ?? accent.gray" />
                            {{ card.label }}
                        </p>
                        <p class="mt-3 text-2xl font-semibold tabular-nums" dir="ltr">{{ card.count.toLocaleString() }}</p>
                    </Link>
                    <div v-if="card.breakdown.length" class="mt-3 flex flex-wrap gap-x-3 gap-y-1 border-t border-neutral-100 pt-3 text-xs text-neutral-500">
                        <Link v-for="item in card.breakdown" :key="item.value" :href="item.href" class="flex items-center gap-1.5 hover:text-neutral-900">
                            <span class="size-1.5 rounded-full" :class="accent[item.color ?? 'gray'] ?? accent.gray" />
                            {{ item.label }}
                            <span class="tabular-nums">{{ item.count }}</span>
                        </Link>
                    </div>
                </div>
            </section>

            <!-- Shortcuts -->
            <section v-if="shortcuts.length">
                <h2 class="mb-3 text-base font-semibold">{{ t('ui.home.shortcuts') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <div v-for="shortcut in shortcuts" :key="shortcut.href" class="card flex h-12 items-center gap-3 px-4 transition hover:border-neutral-300">
                        <Link :href="shortcut.href" class="flex min-w-0 flex-1 items-center gap-2.5 font-medium">
                            <Icon :name="shortcut.icon" class="text-neutral-500" />
                            <span class="truncate">{{ shortcut.label }}</span>
                        </Link>
                        <Link v-if="shortcut.pill" :href="shortcut.pill.href">
                            <Indicator :label="`${shortcut.pill.count} ${shortcut.pill.label}`" :color="shortcut.pill.color" />
                        </Link>
                        <Link :href="shortcut.href" class="text-neutral-400 hover:text-neutral-700">
                            <Icon name="arrow-forward" :size="14" class="rtl:-scale-x-100" />
                        </Link>
                    </div>
                </div>
            </section>

            <!-- Reports & masters -->
            <section>
                <h2 class="mb-3 text-base font-semibold">{{ t('ui.home.links') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <div v-for="card in link_cards" :key="card.href" class="card p-4">
                        <Link :href="card.href" class="mb-3 flex items-center gap-2 font-semibold hover:underline">
                            <Icon :name="card.icon" class="text-neutral-500" />
                            {{ card.label }}
                        </Link>
                        <ul class="space-y-0.5">
                            <li v-for="link in card.links" :key="link.href">
                                <Link :href="link.href" class="flex h-7 items-center justify-between rounded-md px-2 text-neutral-700 hover:bg-neutral-50">
                                    <span class="truncate">{{ link.label }}</span>
                                    <span v-if="link.count !== undefined" class="text-xs text-neutral-400 tabular-nums">{{ link.count }}</span>
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>
        </div>
    </AppShell>
</template>
