<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import Icon from '@/Components/Icon.vue';
import { useT } from '@/lib/i18n';
import type { Schema } from '@/types';

defineProps<{ schema: Schema; current: 'list' | 'kanban' }>();

const t = useT();
</script>

<template>
    <div v-if="schema.status_field" class="inline-flex h-8 rounded-md bg-neutral-100 p-0.5">
        <Link
            :href="`/app/${schema.slug}`"
            class="flex items-center gap-1.5 rounded px-2.5"
            :class="current === 'list' ? 'bg-white font-medium shadow-sm' : 'text-neutral-600'"
        >
            <Icon name="list" :size="14" />
            {{ t('ui.view.list') }}
        </Link>
        <Link
            :href="`/app/${schema.slug}/kanban`"
            class="flex items-center gap-1.5 rounded px-2.5"
            :class="current === 'kanban' ? 'bg-white font-medium shadow-sm' : 'text-neutral-600'"
        >
            <Icon name="kanban" :size="14" />
            {{ t('ui.view.kanban') }}
        </Link>
    </div>
</template>
