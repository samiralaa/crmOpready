<script setup lang="ts">
import { computed } from 'vue';

export type IconName =
    | 'home'
    | 'chart'
    | 'users'
    | 'search'
    | 'plus'
    | 'more'
    | 'chevron-down'
    | 'arrow-forward'
    | 'sort'
    | 'refresh'
    | 'x'
    | 'menu'
    | 'clock'
    | 'user'
    | 'list'
    | 'file-plus'
    | 'inbox'
    | 'log-out'
    | 'trash'
    | 'check'
    | 'box'
    | 'settings'
    | 'kanban'
    | 'printer'
    | 'external'
    | 'whatsapp'
    | 'bell'
    | 'send'
    | 'zap'
    | 'paperclip'
    | 'image'
    | 'mic'
    | 'map-pin'
    | 'check-double'
    | 'alert'
    | 'template'
    | 'lock'
    | 'sparkles';

const props = withDefaults(defineProps<{ name: IconName | string; size?: number }>(), { size: 16 });

// Simple line icons (24×24 grid, stroked) so the UI needs no icon package.
const circle = (cx: number, cy: number, r: number): string => `M${cx - r} ${cy}a${r} ${r} 0 1 0 ${r * 2} 0a${r} ${r} 0 1 0 ${-r * 2} 0`;

const icons: Record<IconName, string[]> = {
    home: ['M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z'],
    chart: ['M3 21h18', 'M6 17v-5', 'M11 17V7', 'M16 17v-8', 'M21 17V4'],
    users: [circle(9, 8, 3.5), 'M2.5 20c0-3.6 2.9-6.5 6.5-6.5s6.5 2.9 6.5 6.5', 'M16 4.6a3.5 3.5 0 0 1 0 6.8', 'M21.5 20c0-2.8-1.6-5.1-4-6.1'],
    search: [circle(11, 11, 7), 'm20 20-4-4'],
    plus: ['M12 5v14', 'M5 12h14'],
    more: [circle(5, 12, 1), circle(12, 12, 1), circle(19, 12, 1)],
    'chevron-down': ['m6 9 6 6 6-6'],
    'arrow-forward': ['M5 12h14', 'm13 6 6 6-6 6'],
    sort: ['M7 4v16', 'M3 8l4-4 4 4', 'M17 20V4', 'm13 16 4 4 4-4'],
    refresh: ['M20 12a8 8 0 1 1-2.34-5.66', 'M20 4v5h-5'],
    x: ['M6 6l12 12', 'M18 6 6 18'],
    menu: ['M4 6h16', 'M4 12h16', 'M4 18h16'],
    clock: [circle(12, 12, 9), 'M12 7v5l3 2'],
    user: [circle(12, 8, 4), 'M4 21c0-4 3.6-7 8-7s8 3 8 7'],
    list: ['M9 6h12', 'M9 12h12', 'M9 18h12', 'M4 6h.01', 'M4 12h.01', 'M4 18h.01'],
    'file-plus': ['M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z', 'M14 3v5h5', 'M12 11v6', 'M9 14h6'],
    inbox: ['M3 13h5l2 3h4l2-3h5', 'M5.5 5h13L21 13v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z'],
    'log-out': ['M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4', 'm10 17-5-5 5-5', 'M5 12h11'],
    trash: ['M4 7h16', 'M10 11v6', 'M14 11v6', 'M6 7l1 13h10l1-13', 'M9 7V4h6v3'],
    check: ['m5 12 5 5 9-10'],
    box: ['M21 8 12 3 3 8v8l9 5 9-5z', 'm3 8 9 5 9-5', 'M12 13v8'],
    settings: [circle(12, 12, 3), 'M12 2v3', 'M12 19v3', 'M4.9 4.9l2.1 2.1', 'M17 17l2.1 2.1', 'M2 12h3', 'M19 12h3', 'M4.9 19.1 7 17', 'M17 7l2.1-2.1'],
    kanban: ['M4 4h4v16H4z', 'M10 4h4v10h-4z', 'M16 4h4v13h-4z'],
    printer: ['M7 9V3h10v6', 'M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2', 'M7 14h10v7H7z'],
    external: ['M14 4h6v6', 'M20 4l-9 9', 'M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5'],
    whatsapp: ['M4.5 19.5 5.6 16A8.5 8.5 0 1 1 8.3 18.6z', 'M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 .8a3.5 3.5 0 0 1-1.8-1.8l.8-1-1-2z'],
    bell: ['M6 16V11a6 6 0 1 1 12 0v5l1.5 2h-15z', 'M10 21h4'],
    send: ['M4 12 20 4l-4 16-4-7z', 'M12 13l8-9'],
    zap: ['M13 3 5 14h6l-1 7 8-11h-6z'],
    paperclip: ['M20 11.5 12.2 19.3a5 5 0 0 1-7-7L13 4.5a3.3 3.3 0 0 1 4.7 4.7l-7.8 7.8a1.7 1.7 0 0 1-2.4-2.4L14.8 7.3'],
    image: ['M4 5h16v14H4z', 'm4 16 5-5 4 4 2-2 5 5', circle(15.5, 9, 1.5)],
    mic: ['M9 5a3 3 0 0 1 6 0v6a3 3 0 0 1-6 0z', 'M5.5 11a6.5 6.5 0 0 0 13 0', 'M12 17.5V21'],
    'map-pin': ['M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z', circle(12, 9.5, 2.5)],
    'check-double': ['m2 12 5 5 9-10', 'm11 16 1.5 1.5L22 7'],
    alert: [circle(12, 12, 9), 'M12 7.5v5.5', 'M12 16.5h.01'],
    template: ['M4 4h16v5H4z', 'M4 13h7v7H4z', 'M15 13h5', 'M15 17h5'],
    lock: ['M6 11h12v10H6z', 'M8.5 11V7.5a3.5 3.5 0 0 1 7 0V11'],
    sparkles: ['M10 3l1.8 4.7 4.7 1.8-4.7 1.8L10 16l-1.8-4.7-4.7-1.8 4.7-1.8z', 'M18 14l.9 2.1 2.1.9-2.1.9-.9 2.1-.9-2.1-2.1-.9 2.1-.9z', 'M18 3v3', 'M16.5 4.5h3'],
};

const paths = computed(() => icons[props.name as IconName] ?? icons.list);
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.75"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        class="shrink-0"
    >
        <path v-for="d in paths" :key="d" :d="d" />
    </svg>
</template>
