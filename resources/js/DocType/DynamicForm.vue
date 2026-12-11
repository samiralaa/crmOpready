<script setup lang="ts">
import { computed, reactive } from 'vue';

import Icon from '@/Components/Icon.vue';
import ChildTable from '@/DocType/ChildTable.vue';
import FieldInput from '@/DocType/FieldInput.vue';
import type { Field, Schema, Values } from '@/types';

const props = defineProps<{
    schema: Schema;
    values: Values;
    errors: Record<string, string | undefined>;
    disabled?: boolean;
    isNew?: boolean;
}>();

const emit = defineEmits<{ update: [name: string, value: unknown] }>();

const fieldsByName = computed(() => new Map<string, Field>(props.schema.fields.map((field) => [field.name, field])));
const collapsed = reactive<Record<number, boolean>>({});

const gridClass: Record<number, string> = {
    1: 'md:grid-cols-1',
    2: 'md:grid-cols-2',
    3: 'md:grid-cols-3',
};

function fieldsOf(names: string[]): Field[] {
    return names.map((name) => fieldsByName.value.get(name)).filter((field): field is Field => field !== undefined);
}

// A new record cannot fill read-only fields (AI rating, conversion links,
// totals), so they are left out until there is something to show.
const layout = computed(() =>
    props.isNew
        ? props.schema.layout
              .map((section) => ({
                  ...section,
                  columns: section.columns
                      .map((column) => column.filter((name) => !fieldsByName.value.get(name)?.read_only || fieldsByName.value.get(name)?.type === 'Table'))
                      .filter((column) => column.length > 0),
              }))
              .filter((section) => section.columns.length > 0)
        : props.schema.layout,
);

function errorFor(field: Field): string | undefined {
    return props.errors[field.name] ?? props.errors[`custom.${field.name}`];
}
</script>

<template>
    <div class="card divide-y divide-neutral-200">
        <section v-for="(section, index) in layout" :key="index" class="px-5 py-5">
            <button
                v-if="section.label"
                type="button"
                class="mb-4 flex w-full items-center gap-1.5 text-start text-sm font-semibold"
                @click="collapsed[index] = !collapsed[index]"
            >
                {{ section.label }}
                <Icon name="chevron-down" :size="14" class="text-neutral-400 transition" :class="{ 'rotate-90 rtl:-rotate-90': collapsed[index] }" />
            </button>

            <div v-show="!collapsed[index]" class="grid gap-x-8 gap-y-4" :class="gridClass[Math.min(section.columns.length, 3)]">
                <div v-for="(column, columnIndex) in section.columns" :key="columnIndex" class="space-y-4">
                    <div v-for="field in fieldsOf(column)" :key="field.name">
                        <label v-if="field.type !== 'Check'" :for="`field-${field.name}`" class="label">
                            {{ field.label }}
                            <span v-if="field.required" class="text-red-500">*</span>
                        </label>

                        <ChildTable
                            v-if="field.type === 'Table'"
                            :field="field"
                            :model-value="values[field.name]"
                            :disabled="disabled"
                            :errors="errors"
                            @update:model-value="(rows) => emit('update', field.name, rows)"
                        />

                        <template v-else>
                            <FieldInput
                                :field="field"
                                :model-value="values[field.name]"
                                :disabled="disabled"
                                :invalid="Boolean(errorFor(field))"
                                @update:model-value="(value) => emit('update', field.name, value)"
                            />

                            <p v-if="errorFor(field)" class="mt-1 text-xs text-red-600">{{ errorFor(field) }}</p>
                        </template>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
