<script setup lang="ts">
import { computed } from 'vue';

import { useT } from '@/lib/i18n';
import type { Field, ListQuery, Schema, SidebarGroup } from '@/types';

const props = defineProps<{
    schema: Schema;
    groups: SidebarGroup[];
    query: ListQuery;
}>();

const emit = defineEmits<{ filter: [field: string, value: string] }>();

const t = useT();

const fieldsByName = computed(() => new Map<string, Field>(props.schema.fields.map((field) => [field.name, field])));

const dots: Record<string, string> = {
    blue: 'bg-blue-500',
    green: 'bg-green-500',
    orange: 'bg-orange-500',
    red: 'bg-red-500',
    yellow: 'bg-yellow-500',
    purple: 'bg-purple-500',
    gray: 'bg-neutral-400',
};

const visibleGroups = computed(() =>
    props.groups
        .map((group) => ({ group, field: fieldsByName.value.get(group.field) }))
        .filter((entry): entry is { group: SidebarGroup; field: Field } => entry.field !== undefined && entry.group.counts.length > 0),
);

function optionFor(field: Field, value: string | number) {
    return field.options.find((option) => String(option.value) === String(value));
}

function isActive(field: string, value: string | number): boolean {
    return String(props.query.filters[field] ?? '') === String(value);
}

function toggle(field: string, value: string | number): void {
    emit('filter', field, isActive(field, value) ? '' : String(value));
}
</script>

<template>
    <div class="space-y-6">
        <div v-for="{ group, field } in visibleGroups" :key="group.field">
            <p class="mb-1.5 px-2 text-[11px] font-medium tracking-wide text-neutral-400">{{ field.label }}</p>
            <ul class="space-y-0.5">
                <li v-for="item in group.counts" :key="String(item.value)">
                    <button
                        type="button"
                        class="flex h-7 w-full items-center gap-2 rounded-md px-2 text-start"
                        :class="isActive(field.name, item.value) ? 'bg-neutral-100 font-medium' : 'text-neutral-700 hover:bg-neutral-50'"
                        @click="toggle(field.name, item.value)"
                    >
                        <span v-if="optionFor(field, item.value)?.color" class="size-2 rounded-full" :class="dots[optionFor(field, item.value)!.color!] ?? dots.gray" />
                        <span class="flex-1 truncate">{{ optionFor(field, item.value)?.label ?? item.value }}</span>
                        <span class="text-xs text-neutral-400 tabular-nums">{{ item.count }}</span>
                    </button>
                </li>
            </ul>
        </div>

        <p v-if="visibleGroups.length === 0" class="px-2 text-xs text-neutral-400">{{ t('ui.list.sidebar_empty') }}</p>
    </div>
</template>
