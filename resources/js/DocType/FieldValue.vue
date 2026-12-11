<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Indicator from '@/Components/Indicator.vue';
import { useT } from '@/lib/i18n';
import type { Field, SharedProps } from '@/types';

const props = defineProps<{ field: Field; value: unknown; badge?: boolean }>();

const page = usePage<SharedProps>();
const t = useT();

const display = computed<string>(() => {
    const value = props.value;

    if (value === null || value === undefined || value === '') {
        return '—';
    }

    switch (props.field.type) {
        case 'Select':
        case 'Link':
            return props.field.options.find((option) => String(option.value) === String(value))?.label ?? String(value);
        case 'Check':
            return value ? t('ui.form.yes') : t('ui.form.no');
        case 'Currency':
            return new Intl.NumberFormat(page.props.app.locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value));
        case 'Percent':
            return `${new Intl.NumberFormat(page.props.app.locale).format(Number(value))}%`;
        case 'Datetime':
            return new Date(String(value)).toLocaleString(page.props.app.locale);
        default:
            return String(value);
    }
});

const option = computed(() => props.field.options.find((o) => String(o.value) === String(props.value)));

const ltr = computed(() => ['Phone', 'Email', 'Int', 'Float', 'Currency', 'Percent'].includes(props.field.type));
</script>

<template>
    <Indicator v-if="badge && field.type === 'Select' && option?.color" :label="display" :color="option.color" />
    <span v-else :dir="ltr ? 'ltr' : undefined">{{ display }}</span>
</template>
