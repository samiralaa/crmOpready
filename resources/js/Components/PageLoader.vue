<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';

import { useT } from '@/lib/i18n';

/**
 * Round loader shown while moving between pages (instead of Inertia's top
 * bar). It waits a moment before appearing, so fast pages don't flash it,
 * and it never blocks clicks.
 */
const DELAY_MS = 250;

const t = useT();
const visible = ref(false);
let pending = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const stopStart = router.on('start', (event) => {
    // Background reloads (polling, "async" requests) stay silent.
    if (event.detail.visit.showProgress === false) {
        return;
    }

    pending++;
    clearTimeout(timer);
    timer = setTimeout(() => (visible.value = true), DELAY_MS);
});

const stopFinish = router.on('finish', (event) => {
    if (event.detail.visit.showProgress === false) {
        return;
    }

    pending = Math.max(0, pending - 1);

    if (pending === 0) {
        clearTimeout(timer);
        visible.value = false;
    }
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    stopStart();
    stopFinish();
});
</script>

<template>
    <Transition
        enter-active-class="transition duration-150 ease-out"
        enter-from-class="scale-90 opacity-0"
        leave-active-class="transition duration-150 ease-in"
        leave-to-class="scale-90 opacity-0"
    >
        <div v-if="visible" class="pointer-events-none fixed inset-0 z-[70] flex items-center justify-center" role="status" aria-live="polite">
            <div class="flex size-14 items-center justify-center rounded-full bg-white shadow-lg ring-1 ring-black/5">
                <svg class="size-8 animate-spin text-blue-600" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity="0.15" stroke-width="2.5" />
                    <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                </svg>
            </div>
            <span class="sr-only">{{ t('ui.loading') }}</span>
        </div>
    </Transition>
</template>
