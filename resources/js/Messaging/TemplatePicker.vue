<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import Icon from '@/Components/Icon.vue';
import { useT } from '@/lib/i18n';
import type { WhatsAppTemplate } from '@/types';

const props = defineProps<{
    templates: WhatsAppTemplate[];
    sending: boolean;
    defaults?: string[];
}>();

const emit = defineEmits<{
    send: [templateId: number, params: string[]];
    close: [];
}>();

const t = useT();
const selectedId = ref<number | null>(props.templates[0]?.id ?? null);
const params = ref<string[]>([]);

const selected = computed(() => props.templates.find((template) => template.id === selectedId.value) ?? null);

watch(
    selected,
    (template) => {
        params.value = Array.from({ length: template?.variables ?? 0 }, (_, i) => props.defaults?.[i] ?? '');
    },
    { immediate: true },
);

// The message as the customer will see it.
const preview = computed(() =>
    (selected.value?.body ?? '').replace(/\{\{\s*(\d+)\s*\}\}/g, (match, n: string) => params.value[Number(n) - 1] || match),
);

const ready = computed(() => selected.value !== null && params.value.every((value) => value.trim() !== ''));

function send(): void {
    if (selected.value && ready.value) {
        emit('send', selected.value.id, params.value);
    }
}
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-neutral-900/20 p-4" @click.self="emit('close')">
        <div class="card w-full max-w-lg shadow-2xl">
            <div class="flex items-center justify-between border-b border-neutral-200 px-4 py-3">
                <h2 class="font-semibold">{{ t('ui.inbox.send_template') }}</h2>
                <button type="button" class="btn-ghost size-8 px-0" :aria-label="t('ui.common.cancel')" @click="emit('close')">
                    <Icon name="x" />
                </button>
            </div>

            <div v-if="templates.length === 0" class="p-6 text-center text-neutral-500">{{ t('ui.inbox.no_templates') }}</div>

            <div v-else class="space-y-4 p-4">
                <div>
                    <label class="label">{{ t('ui.inbox.template') }}</label>
                    <select v-model="selectedId" class="input">
                        <option v-for="template in templates" :key="template.id" :value="template.id">{{ template.name }} · {{ template.language }}</option>
                    </select>
                </div>

                <div v-for="(_, index) in params" :key="index">
                    <label class="label">{{ t('ui.inbox.variable', { n: index + 1 }) }}</label>
                    <input v-model="params[index]" class="input" />
                </div>

                <div>
                    <p class="label">{{ t('ui.inbox.preview') }}</p>
                    <p class="rounded-lg bg-green-50 px-3 py-2 whitespace-pre-line">{{ preview }}</p>
                </div>
            </div>

            <div class="flex justify-end gap-2 border-t border-neutral-200 px-4 py-3">
                <button type="button" class="btn-secondary" @click="emit('close')">{{ t('ui.common.cancel') }}</button>
                <button type="button" class="btn-primary" :disabled="!ready || sending" @click="send">
                    <Icon name="send" :size="14" class="rtl:-scale-x-100" />
                    {{ t('ui.inbox.send') }}
                </button>
            </div>
        </div>
    </div>
</template>
