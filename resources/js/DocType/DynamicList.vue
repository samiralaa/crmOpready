<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import Icon from '@/Components/Icon.vue';
import FieldValue from '@/DocType/FieldValue.vue';
import { timeAgo } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Field, ListChange, ListQuery, Paginated, RecordData, Schema, SharedProps } from '@/types';

const props = defineProps<{
    schema: Schema;
    records: Paginated<RecordData>;
    query: ListQuery;
}>();

const emit = defineEmits<{ go: [changes: ListChange] }>();

const page = usePage<SharedProps>();
const t = useT();

const fieldsByName = computed(() => new Map<string, Field>(props.schema.fields.map((field) => [field.name, field])));
const titleField = computed(() => fieldsByName.value.get(props.schema.title_field));
const statusField = computed(() => (props.schema.status_field ? fieldsByName.value.get(props.schema.status_field) : undefined));

// Title, then status, then up to three more list columns — a compact desk list.
const columns = computed(() =>
    props.schema.list_fields
        .filter((name) => name !== props.schema.title_field && name !== props.schema.status_field)
        .map((name) => fieldsByName.value.get(name))
        .filter((field): field is Field => field !== undefined)
        .slice(0, 3),
);

const filterFields = computed(() => props.schema.filter_fields.map((name) => fieldsByName.value.get(name)).filter((f): f is Field => f !== undefined));

const sortOptions = computed(() => [
    { value: 'created_at', label: t('ui.list.sort_created') },
    { value: 'updated_at', label: t('ui.list.sort_updated') },
    { value: 'number', label: t('ui.list.number') },
    ...props.schema.list_fields
        .map((name) => fieldsByName.value.get(name))
        .filter((f): f is Field => f !== undefined)
        .map((f) => ({ value: f.name, label: f.label })),
]);

const sortColumn = computed(() => props.query.sort.replace(/^-/, ''));
const sortDesc = computed(() => props.query.sort.startsWith('-'));

const baseUrl = computed(() => `/app/${props.schema.slug}`);
const hasFilters = computed(() => props.query.q !== '' || Object.values(props.query.filters).some((v) => v !== '' && v !== null));

const search = ref(props.query.q);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => props.query.q,
    (value) => {
        if (value !== search.value) {
            search.value = value;
        }
    },
);

watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        if (value !== props.query.q) {
            emit('go', { q: value });
        }
    }, 300);
});

function setFilter(field: string, value: string): void {
    emit('go', { filters: { ...props.query.filters, [field]: value } });
}

function setSort(column: string, desc: boolean): void {
    emit('go', { sort: desc ? `-${column}` : column });
}

const from = computed(() => (props.records.meta.total === 0 ? 0 : (props.records.meta.current_page - 1) * props.records.meta.per_page + 1));
const to = computed(() => from.value + props.records.data.length - Math.min(1, props.records.data.length));
</script>

<template>
    <div class="space-y-3">
        <!-- Standard filters -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative w-56">
                <Icon name="search" :size="14" class="pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 text-neutral-400" />
                <input v-model="search" type="search" class="input ps-8" :placeholder="t('ui.list.search')" />
            </div>

            <select
                v-for="field in filterFields"
                :key="field.name"
                class="input w-40"
                :class="query.filters[field.name] ? 'text-neutral-900' : 'text-neutral-400'"
                :value="query.filters[field.name] ?? ''"
                @change="setFilter(field.name, ($event.target as HTMLSelectElement).value)"
            >
                <option value="">{{ field.label }}</option>
                <option v-for="option in field.options" :key="option.value" :value="String(option.value)" class="text-neutral-900">{{ option.label }}</option>
            </select>

            <button v-if="hasFilters" type="button" class="btn-ghost px-2 text-neutral-500" @click="emit('go', { q: '', filters: {} })">
                <Icon name="x" :size="14" />
                {{ t('ui.list.clear') }}
            </button>

            <div class="ms-auto flex items-center gap-1">
                <button type="button" class="btn-secondary size-8 px-0" :title="t('ui.list.direction')" @click="setSort(sortColumn, !sortDesc)">
                    <Icon name="sort" :size="14" />
                </button>
                <select class="input w-auto" :value="sortColumn" @change="setSort(($event.target as HTMLSelectElement).value, sortDesc)">
                    <option v-for="option in sortOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </div>
        </div>

        <!-- Result list -->
        <div class="card overflow-hidden">
            <div class="flex h-10 items-center gap-4 border-b border-neutral-200 bg-neutral-50 px-4 text-xs text-neutral-500">
                <span class="min-w-0 flex-[2]">{{ titleField?.label ?? t('ui.list.number') }}</span>
                <span v-if="statusField" class="hidden w-28 sm:block">{{ statusField.label }}</span>
                <span v-for="field in columns" :key="field.name" class="hidden min-w-0 flex-1 truncate md:block">{{ field.label }}</span>
                <span class="w-36 text-end whitespace-nowrap tabular-nums">{{ t('ui.list.range', { from, to, total: records.meta.total }) }}</span>
            </div>

            <Link
                v-for="record in records.data"
                :key="record.id"
                :href="`${baseUrl}/${record.id}`"
                class="flex h-11 items-center gap-4 border-b border-neutral-100 px-4 last:border-b-0 hover:bg-neutral-50"
            >
                <span class="min-w-0 flex-[2] truncate font-medium">{{ record.title ?? record.number }}</span>
                <span v-if="statusField" class="hidden w-28 sm:block">
                    <FieldValue :field="statusField" :value="record.values[statusField.name]" badge />
                </span>
                <span v-for="field in columns" :key="field.name" class="hidden min-w-0 flex-1 truncate text-neutral-600 md:block">
                    <FieldValue :field="field" :value="record.values[field.name]" badge />
                </span>
                <span class="flex w-36 items-center justify-end gap-2 text-xs whitespace-nowrap text-neutral-400">
                    <span :title="record.updated_at ?? ''">{{ timeAgo(record.updated_at, page.props.app.locale) }}</span>
                    <span class="hidden xl:inline" dir="ltr">{{ record.number }}</span>
                </span>
            </Link>

            <div v-if="records.data.length === 0" class="grid place-items-center gap-3 px-6 py-16 text-center text-neutral-500">
                <Icon name="inbox" :size="32" class="text-neutral-300" />
                <p>{{ hasFilters ? t('ui.list.no_match') : t('ui.list.empty', { doctype: schema.label }) }}</p>
                <Link v-if="schema.abilities.create && !hasFilters" :href="`${baseUrl}/new`" class="btn-primary">
                    <Icon name="plus" :size="14" />
                    {{ t('ui.list.create_first', { doctype: schema.label }) }}
                </Link>
            </div>
        </div>

        <!-- Paging -->
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="inline-flex rounded-md bg-neutral-100 p-0.5">
                <button
                    v-for="size in [20, 100, 500]"
                    :key="size"
                    type="button"
                    class="h-7 rounded px-3 text-xs tabular-nums"
                    :class="query.per_page === size ? 'bg-white font-medium shadow-sm' : 'text-neutral-600'"
                    @click="emit('go', { per_page: size })"
                >
                    {{ size }}
                </button>
            </div>

            <div v-if="records.meta.last_page > 1" class="flex items-center gap-1">
                <button type="button" class="btn-secondary" :disabled="records.meta.current_page <= 1" @click="emit('go', { page: records.meta.current_page - 1 })">
                    {{ t('ui.list.prev') }}
                </button>
                <span class="px-2 text-xs text-neutral-500">{{ t('ui.list.page', { page: records.meta.current_page, last: records.meta.last_page }) }}</span>
                <button
                    type="button"
                    class="btn-secondary"
                    :disabled="records.meta.current_page >= records.meta.last_page"
                    @click="emit('go', { page: records.meta.current_page + 1 })"
                >
                    {{ t('ui.list.next') }}
                </button>
            </div>
        </div>
    </div>
</template>
