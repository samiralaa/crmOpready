<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';

import Icon from '@/Components/Icon.vue';
import DynamicList from '@/DocType/DynamicList.vue';
import ListSidebar from '@/DocType/ListSidebar.vue';
import ViewSwitch from '@/DocType/ViewSwitch.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';
import type { ListChange, ListQuery, Paginated, RecordData, Schema, SidebarGroup } from '@/types';

const props = defineProps<{
    schema: Schema;
    records: Paginated<RecordData>;
    query: ListQuery;
    sidebar: SidebarGroup[];
}>();

const t = useT();

function go(changes: ListChange): void {
    const next = {
        q: props.query.q,
        filters: { ...props.query.filters },
        sort: props.query.sort,
        per_page: props.query.per_page,
        page: 1,
        ...changes,
    };

    const filters = Object.fromEntries(Object.entries(next.filters).filter(([, value]) => value !== '' && value !== null && value !== undefined));

    router.get(
        `/app/${props.schema.slug}`,
        {
            q: next.q || undefined,
            filters,
            sort: next.sort,
            per_page: next.per_page !== 20 ? next.per_page : undefined,
            page: next.page > 1 ? next.page : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function refresh(): void {
    router.reload({ only: ['records', 'sidebar'] });
}
</script>

<template>
    <AppShell :title="schema.label">
        <template #actions>
            <ViewSwitch :schema="schema" current="list" />
            <button type="button" class="btn-secondary size-8 px-0" :title="t('ui.list.refresh')" @click="refresh">
                <Icon name="refresh" :size="14" />
            </button>
            <Link v-if="schema.abilities.create" :href="`/app/${schema.slug}/import`" class="btn-secondary">
                <Icon name="file-plus" :size="14" />
                {{ t('ui.import.button') }}
            </Link>
            <Link v-if="schema.abilities.create" :href="`/app/${schema.slug}/new`" class="btn-primary">
                <Icon name="plus" :size="14" />
                {{ t('ui.list.add', { doctype: schema.label }) }}
            </Link>
        </template>

        <template #sidebar>
            <ListSidebar :schema="schema" :groups="sidebar" :query="query" @filter="(field, value) => go({ filters: { ...query.filters, [field]: value } })" />
        </template>

        <DynamicList :schema="schema" :records="records" :query="query" @go="go" />
    </AppShell>
</template>
