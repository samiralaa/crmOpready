<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ label: string; color?: string | null }>();

// Status pill with a coloured dot, the way ERP desks show document status.
const styles: Record<string, { pill: string; dot: string }> = {
    blue: { pill: 'bg-blue-50 text-blue-700', dot: 'bg-blue-500' },
    green: { pill: 'bg-green-50 text-green-700', dot: 'bg-green-500' },
    orange: { pill: 'bg-orange-50 text-orange-700', dot: 'bg-orange-500' },
    red: { pill: 'bg-red-50 text-red-700', dot: 'bg-red-500' },
    yellow: { pill: 'bg-yellow-50 text-yellow-800', dot: 'bg-yellow-500' },
    purple: { pill: 'bg-purple-50 text-purple-700', dot: 'bg-purple-500' },
    gray: { pill: 'bg-neutral-100 text-neutral-600', dot: 'bg-neutral-400' },
};

const style = computed(() => styles[props.color ?? 'gray'] ?? styles.gray!);
</script>

<template>
    <span class="inline-flex h-5 items-center gap-1.5 rounded-full px-2 text-xs font-medium whitespace-nowrap" :class="style.pill">
        <span class="size-1.5 rounded-full" :class="style.dot" />
        {{ label }}
    </span>
</template>
