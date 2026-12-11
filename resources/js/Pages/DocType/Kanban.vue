<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import Icon from '@/Components/Icon.vue';
import FieldValue from '@/DocType/FieldValue.vue';
import ViewSwitch from '@/DocType/ViewSwitch.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { initials, money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Field, KanbanColumn, RecordData, Schema, SharedProps } from '@/types';

const props = defineProps<{
    schema: Schema;
    columns: KanbanColumn[];
    sum_field: string | null;
    query: { q: string; filters: Record<string, string> };
}>();

const page = usePage<SharedProps>();
const t = useT();
const locale = computed(() => page.props.app.locale);

const fieldsByName = computed(() => new Map<string, Field>(props.schema.fields.map((field) => [field.name, field])));
const statusField = computed(() => props.schema.status_field ?? '');
const ownerField = computed(() => fieldsByName.value.get('owner_id'));
const sumField = computed(() => (props.sum_field ? fieldsByName.value.get(props.sum_field) : undefined));
const lostReasonField = computed(() => fieldsByName.value.get('lost_reason_id'));

const dots: Record<string, string> = {
    blue: 'bg-blue-500',
    green: 'bg-green-500',
    orange: 'bg-orange-500',
    red: 'bg-red-500',
    yellow: 'bg-yellow-500',
    purple: 'bg-purple-500',
    gray: 'bg-neutral-400',
};

const dragging = ref<{ record: RecordData; from: string } | null>(null);
const overColumn = ref<string | null>(null);
const pendingLost = ref<{ record: RecordData; to: string } | null>(null);
const lostReason = ref('');

const error = computed(() => Object.values(page.props.errors ?? {})[0] ?? null);

function ownerName(record: RecordData): string | null {
    const value = record.values.owner_id;
    return ownerField.value?.options.find((o) => String(o.value) === String(value))?.label ?? null;
}

function onDragStart(record: RecordData, from: string): void {
    if (record.can.write) {
        dragging.value = { record, from };
    }
}

function onDrop(to: string): void {
    const drag = dragging.value;
    dragging.value = null;
    overColumn.value = null;

    if (!drag || drag.from === to) {
        return;
    }

    // Losing needs a reason: ask for it first.
    if (to === 'lost' && lostReasonField.value) {
        pendingLost.value = { record: drag.record, to };
        lostReason.value = '';
        return;
    }

    move(drag.record, { [statusField.value]: to });
}

function move(record: RecordData, values: Record<string, string | number>): void {
    router.put(`/app/${props.schema.slug}/${record.id}`, values, { preserveScroll: true });
}

function confirmLost(): void {
    if (pendingLost.value && lostReason.value) {
        move(pendingLost.value.record, { [statusField.value]: pendingLost.value.to, lost_reason_id: Number(lostReason.value) });
        pendingLost.value = null;
    }
}
</script>

<template>
    <AppShell :title="schema.label">
        <template #actions>
            <ViewSwitch :schema="schema" current="kanban" />
            <Link v-if="schema.abilities.create" :href="`/app/${schema.slug}/new`" class="btn-primary">
                <Icon name="plus" :size="14" />
                {{ t('ui.list.add', { doctype: schema.label }) }}
            </Link>
        </template>

        <template #sidebar>
            <div class="space-y-1 px-2 text-xs text-neutral-500">
                <p>{{ t('ui.kanban.hint') }}</p>
            </div>
        </template>

        <div v-if="error" class="mb-3 rounded-md bg-red-50 px-3 py-2 text-red-800">{{ error }}</div>

        <div class="flex gap-3 overflow-x-auto pb-4">
            <section
                v-for="column in columns"
                :key="column.value"
                class="flex w-72 shrink-0 flex-col rounded-lg bg-neutral-50 p-2 transition"
                :class="overColumn === column.value ? 'ring-2 ring-neutral-300' : ''"
                @dragover.prevent="overColumn = column.value"
                @dragleave="overColumn = overColumn === column.value ? null : overColumn"
                @drop.prevent="onDrop(column.value)"
            >
                <header class="mb-2 flex items-center gap-2 px-1.5 pt-1">
                    <span class="size-2 rounded-full" :class="dots[column.color ?? 'gray'] ?? dots.gray" />
                    <span class="font-medium">{{ column.label }}</span>
                    <span class="text-xs text-neutral-400 tabular-nums">{{ column.count }}</span>
                    <span v-if="column.sum !== null" class="ms-auto text-xs text-neutral-500 tabular-nums" dir="ltr">{{ money(column.sum, locale) }}</span>
                </header>

                <div class="flex min-h-24 flex-1 flex-col gap-2">
                    <Link
                        v-for="record in column.records"
                        :key="record.id"
                        :href="`/app/${schema.slug}/${record.id}`"
                        :draggable="record.can.write"
                        class="card block cursor-grab p-3 shadow-xs transition hover:border-neutral-300 active:cursor-grabbing"
                        :class="dragging?.record.id === record.id ? 'opacity-50' : ''"
                        @dragstart="onDragStart(record, column.value)"
                        @dragend="dragging = null"
                    >
                        <p class="font-medium">{{ record.title ?? record.number }}</p>
                        <p class="mt-0.5 text-xs text-neutral-400" dir="ltr">{{ record.number }}</p>
                        <div class="mt-3 flex items-center justify-between">
                            <span v-if="sumField" class="text-neutral-700 tabular-nums">
                                <FieldValue :field="sumField" :value="record.values[sumField.name]" />
                            </span>
                            <span
                                v-if="ownerName(record)"
                                class="ms-auto grid size-6 place-items-center rounded-full bg-neutral-200 text-[10px] font-semibold"
                                :title="ownerName(record) ?? ''"
                            >
                                {{ initials(ownerName(record)) }}
                            </span>
                        </div>
                    </Link>

                    <p v-if="column.records.length === 0" class="grid flex-1 place-items-center rounded-md border border-dashed border-neutral-200 py-6 text-xs text-neutral-400">
                        {{ t('ui.kanban.empty') }}
                    </p>
                    <p v-if="column.count > column.records.length" class="px-1.5 text-xs text-neutral-400">
                        {{ t('ui.kanban.more', { n: column.count - column.records.length }) }}
                    </p>
                </div>
            </section>
        </div>

        <!-- Lost reason prompt -->
        <div v-if="pendingLost" class="fixed inset-0 z-50 grid place-items-center bg-neutral-900/20 p-4" @click.self="pendingLost = null">
            <div class="card w-full max-w-sm space-y-4 p-5 shadow-2xl">
                <h2 class="font-semibold">{{ t('ui.kanban.lost_title', { title: pendingLost.record.title ?? pendingLost.record.number }) }}</h2>
                <div>
                    <label class="label">{{ lostReasonField?.label }}</label>
                    <select v-model="lostReason" class="input">
                        <option value="">{{ t('ui.form.select') }}</option>
                        <option v-for="option in lostReasonField?.options ?? []" :key="option.value" :value="String(option.value)">{{ option.label }}</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="pendingLost = null">{{ t('ui.common.cancel') }}</button>
                    <button type="button" class="btn-primary" :disabled="!lostReason" @click="confirmLost">{{ t('ui.common.confirm') }}</button>
                </div>
            </div>
        </div>
    </AppShell>
</template>
