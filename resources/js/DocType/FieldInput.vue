<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

import Icon from '@/Components/Icon.vue';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Field } from '@/types';

const props = defineProps<{
    field: Field;
    modelValue: unknown;
    disabled?: boolean;
    invalid?: boolean;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: unknown] }>();

const t = useT();

const isDisabled = computed(() => props.disabled || props.field.read_only);
const inputId = computed(() => `field-${props.field.name}`);

const isNumeric = computed(() => ['Int', 'Float', 'Currency', 'Percent'].includes(props.field.type));

// "120.0000" from a decimal column shows as 120.
const textValue = computed(() => {
    if (props.modelValue === null || props.modelValue === undefined) {
        return '';
    }

    return isNumeric.value && props.modelValue !== '' && !Number.isNaN(Number(props.modelValue)) ? String(Number(props.modelValue)) : String(props.modelValue);
});

function emitText(event: Event): void {
    const value = (event.target as HTMLInputElement | HTMLTextAreaElement).value;
    emit('update:modelValue', value === '' ? null : value);
}

function emitNumber(event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    emit('update:modelValue', value === '' ? null : Number(value));
}

function emitSelect(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;

    if (value === '') {
        emit('update:modelValue', null);
    } else {
        emit('update:modelValue', props.field.type === 'Link' ? Number(value) : value);
    }
}

function emitCheck(event: Event): void {
    emit('update:modelValue', (event.target as HTMLInputElement).checked);
}

const step = computed(() => {
    switch (props.field.type) {
        case 'Int':
            return '1';
        case 'Currency':
            return '0.01';
        default:
            return 'any';
    }
});
</script>

<template>
    <div v-if="field.type === 'Select' || field.type === 'Link'" class="flex items-center gap-1">
        <select :id="inputId" class="input" :class="{ 'border-red-400': invalid }" :value="textValue" :disabled="isDisabled" @change="emitSelect">
            <option value="">{{ field.read_only && textValue === '' ? '—' : t('ui.form.select') }}</option>
            <option v-for="option in field.options" :key="option.value" :value="String(option.value)">{{ option.label }}</option>
        </select>
        <Link
            v-if="field.type === 'Link' && field.target_slug && textValue !== ''"
            :href="`/app/${field.target_slug}/${textValue}`"
            class="btn-ghost size-8 shrink-0 px-0 text-neutral-400 hover:text-neutral-700"
            :title="t('ui.form.open_link')"
        >
            <Icon name="external" :size="14" class="rtl:-scale-x-100" />
        </Link>
    </div>

    <textarea
        v-else-if="field.type === 'Text' || field.type === 'TextEditor'"
        :id="inputId"
        class="input h-auto min-h-28 py-2"
        :class="{ 'border-red-400': invalid }"
        :value="textValue"
        :disabled="isDisabled"
        @input="emitText"
    />

    <div
        v-else-if="isNumeric && field.read_only"
        :id="inputId"
        dir="ltr"
        class="input flex items-center justify-end bg-neutral-50 font-medium tabular-nums hover:bg-neutral-50"
    >
        {{ textValue === '' ? '—' : field.type === 'Currency' ? money(textValue, 'en', 2) : field.type === 'Percent' ? `${textValue}%` : textValue }}
    </div>

    <input
        v-else-if="isNumeric"
        :id="inputId"
        type="number"
        dir="ltr"
        class="input text-end"
        :class="{ 'border-red-400': invalid }"
        :step="step"
        :min="field.type === 'Percent' ? 0 : undefined"
        :max="field.type === 'Percent' ? 100 : undefined"
        :value="textValue"
        :disabled="isDisabled"
        @input="emitNumber"
    />

    <input
        v-else-if="field.type === 'Date' || field.type === 'Datetime'"
        :id="inputId"
        :type="field.type === 'Date' ? 'date' : 'datetime-local'"
        class="input"
        :class="{ 'border-red-400': invalid }"
        :value="field.type === 'Datetime' ? textValue.slice(0, 16) : textValue"
        :disabled="isDisabled"
        @input="emitText"
    />

    <label v-else-if="field.type === 'Check'" class="inline-flex items-center gap-2">
        <input
            :id="inputId"
            type="checkbox"
            class="size-4 rounded border-neutral-300 accent-neutral-900"
            :checked="Boolean(modelValue)"
            :disabled="isDisabled"
            @change="emitCheck"
        />
        {{ field.label }}
    </label>

    <p v-else-if="field.type === 'Table' || field.type === 'Attach'" class="rounded-md border border-dashed border-neutral-300 px-3 py-2 text-neutral-400">
        {{ t('ui.form.soon') }}
    </p>

    <input
        v-else
        :id="inputId"
        :type="field.type === 'Email' ? 'email' : field.type === 'Phone' ? 'tel' : 'text'"
        :dir="field.type === 'Email' || field.type === 'Phone' ? 'ltr' : undefined"
        class="input"
        :class="[{ 'border-red-400': invalid }, field.type === 'Email' || field.type === 'Phone' ? 'text-end' : '']"
        :value="textValue"
        :disabled="isDisabled"
        @input="emitText"
    />
</template>
