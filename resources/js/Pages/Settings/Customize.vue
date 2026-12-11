<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';

defineProps<{
    doctypes: { name: string; slug: string; label: string; fields: number; custom: number; changes: number }[];
}>();

const t = useT();
</script>

<template>
    <AppShell :title="t('ui.customize.title')">
        <p class="mb-4 max-w-3xl text-neutral-500">{{ t('ui.customize.intro') }}</p>

        <div class="grid max-w-5xl gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <Link
                v-for="doctype in doctypes"
                :key="doctype.name"
                :href="`/app/settings/customize/${doctype.slug}`"
                class="card flex items-center gap-3 p-4 transition hover:border-neutral-300 hover:shadow-sm"
            >
                <span class="grid size-9 place-items-center rounded-md bg-neutral-100"><Icon name="list" :size="16" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-medium">{{ doctype.label }}</span>
                    <span class="block text-xs text-neutral-500">
                        {{ t('ui.customize.counts', { fields: doctype.fields, custom: doctype.custom }) }}
                    </span>
                </span>
                <Icon name="arrow-forward" :size="14" class="text-neutral-400 rtl:-scale-x-100" />
            </Link>
        </div>
    </AppShell>
</template>
