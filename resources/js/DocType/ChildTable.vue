<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Icon from '@/Components/Icon.vue';
import FieldInput from '@/DocType/FieldInput.vue';
import FieldValue from '@/DocType/FieldValue.vue';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Field, RowValue, SharedProps } from '@/types';

type Row = Record<string, RowValue>;

const props = defineProps<{
    field: Field;
    modelValue: unknown;
    disabled?: boolean;
    errors: Record<string, string | undefined>;
}>();

const emit = defineEmits<{ 'update:modelValue': [rows: Row[]] }>();

const page = usePage<SharedProps>();
const t = useT();

const columns = computed(() => props.field.child ?? []);
const rows = computed<Row[]>(() => (Array.isArray(props.modelValue) ? (props.modelValue as Row[]) : []));
const editable = computed(() => !props.disabled && !props.field.read_only);

// Live preview of "amount = qty × rate"; the server recomputes on save.
const hasAmount = computed(() => ['qty', 'rate', 'amount'].every((name) => columns.value.some((c) => c.name === name)));

function amountOf(row: Row): number {
    return Math.round(Number(row.qty ?? 0) * Number(row.rate ?? 0) * 100) / 100;
}

const total = computed(() => rows.value.reduce((sum, row) => sum + amountOf(row), 0));

function cellValue(row: Row, column: Field): unknown {
    return column.name === 'amount' && hasAmount.value ? amountOf(row) : row[column.name];
}

function update(index: number, name: string, value: unknown): void {
    const next = rows.value.map((row) => ({ ...row }));
    next[index]![name] = value as RowValue;

    // Picking a product fills its name and price when they are still empty.
    if (name === 'product_id' && value !== null) {
        const option = columns.value.find((c) => c.name === 'product_id')?.options.find((o) => String(o.value) === String(value));

        if (option && !next[index]!.description) {
            next[index]!.description = option.label;
        }
    }

    emit('update:modelValue', next);
}

function addRow(): void {
    const row: Row = {};

    for (const column of columns.value) {
        row[column.name] = (column.default ?? null) as RowValue;
    }

    emit('update:modelValue', [...rows.value, row]);
}

function removeRow(index: number): void {
    emit('update:modelValue', rows.value.filter((_, i) => i !== index));
}

function errorAt(index: number, name: string): string | undefined {
    return props.errors[`${props.field.name}.${index}.${name}`];
}
</script>

<template>
    <div>
        <div class="overflow-x-auto rounded-md border border-neutral-200">
            <table class="w-full min-w-[640px]">
                <thead class="bg-neutral-50 text-xs text-neutral-500">
                    <tr>
                        <th class="w-10 px-2 py-2 text-start font-medium">#</th>
                        <th v-for="column in columns" :key="column.name" class="px-2 py-2 text-start font-medium">
                            {{ column.label }}
                            <span v-if="column.required && !column.read_only" class="text-red-500">*</span>
                        </th>
                        <th v-if="editable" class="w-10" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, index) in rows" :key="index" class="border-t border-neutral-100 align-top">
                        <td class="px-2 py-2.5 text-xs text-neutral-400 tabular-nums">{{ index + 1 }}</td>
                        <td v-for="column in columns" :key="column.name" class="px-1.5 py-1.5" :class="{ 'min-w-48': column.name === 'description' }">
                            <div v-if="column.read_only" class="px-1.5 py-1.5 text-end tabular-nums" dir="ltr">
                                <FieldValue :field="column" :value="cellValue(row, column)" />
                            </div>
                            <FieldInput
                                v-else
                                :field="column"
                                :model-value="row[column.name]"
                                :disabled="!editable"
                                :invalid="Boolean(errorAt(index, column.name))"
                                :title="errorAt(index, column.name)"
                                @update:model-value="(value) => update(index, column.name, value)"
                            />
                        </td>
                        <td v-if="editable" class="px-1 py-1.5">
                            <button type="button" class="btn-ghost size-8 px-0 text-neutral-400 hover:text-red-600" :aria-label="t('ui.table.remove')" @click="removeRow(index)">
                                <Icon name="x" :size="14" />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="rows.length === 0">
                        <td :colspan="columns.length + 2" class="px-3 py-6 text-center text-neutral-400">{{ t('ui.table.empty') }}</td>
                    </tr>
                </tbody>
                <tfoot v-if="hasAmount && rows.length">
                    <tr class="border-t border-neutral-200 bg-neutral-50 font-medium">
                        <td :colspan="columns.length" class="px-3 py-2 text-end">{{ t('ui.table.total') }}</td>
                        <td class="px-3 py-2 text-end tabular-nums" dir="ltr">{{ money(total, page.props.app.locale, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="mt-2 flex items-center justify-between">
            <button v-if="editable" type="button" class="btn-secondary" @click="addRow">
                <Icon name="plus" :size="14" />
                {{ t('ui.table.add') }}
            </button>
            <p v-if="errors[field.name]" class="text-xs text-red-600">{{ errors[field.name] }}</p>
        </div>
    </div>
</template>
