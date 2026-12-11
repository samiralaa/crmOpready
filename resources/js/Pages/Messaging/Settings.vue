<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';
import type { WhatsAppTemplate } from '@/types';

const props = defineProps<{
    channel: {
        id: number;
        name: string;
        driver: 'fake' | 'meta';
        phone_number_id: string | null;
        display_phone: string | null;
        waba_id: string | null;
        default_country_code: string;
        auto_create_lead: boolean;
        default_owner_id: number | null;
        is_active: boolean;
        has_token: boolean;
        has_secret: boolean;
    } | null;
    templates: WhatsAppTemplate[];
    users: { id: number; name: string }[];
    webhook: { url: string; central_url: string; verify_token_set: boolean; graph_version: string };
}>();

const t = useT();

const form = useForm({
    name: props.channel?.name ?? t('ui.whatsapp.default_name'),
    driver: props.channel?.driver ?? 'fake',
    display_phone: props.channel?.display_phone ?? '',
    phone_number_id: props.channel?.phone_number_id ?? '',
    waba_id: props.channel?.waba_id ?? '',
    access_token: '',
    app_secret: '',
    default_country_code: props.channel?.default_country_code ?? '966',
    auto_create_lead: props.channel?.auto_create_lead ?? true,
    default_owner_id: props.channel?.default_owner_id ?? (null as number | null),
    is_active: props.channel?.is_active ?? true,
});

function save(): void {
    form.put('/app/settings/whatsapp', { preserveScroll: true, onSuccess: () => form.reset('access_token', 'app_secret') });
}

const syncing = ref(false);

function syncTemplates(): void {
    syncing.value = true;
    router.post('/app/settings/whatsapp/templates', {}, { preserveScroll: true, onFinish: () => (syncing.value = false) });
}

const simulation = useForm({ phone: '0501234567', name: 'عميل تجريبي', body: 'السلام عليكم، أريد عرض سعر' });

function simulate(): void {
    simulation.post('/app/settings/whatsapp/simulate', { preserveScroll: true });
}

const copied = ref(false);

async function copyWebhook(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.webhook.central_url);
        copied.value = true;
        setTimeout(() => (copied.value = false), 1500);
    } catch {
        // Clipboard blocked: the URL stays selectable.
    }
}
</script>

<template>
    <AppShell :title="t('ui.whatsapp.title')">
        <template #actions>
            <Link v-if="channel" href="/app/inbox" class="btn-secondary">
                <Icon name="whatsapp" :size="14" />
                {{ t('ui.inbox.title') }}
            </Link>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">{{ t('ui.form.save') }}</button>
        </template>

        <div class="grid max-w-5xl gap-6 lg:grid-cols-[1fr_20rem]">
            <form class="card divide-y divide-neutral-200" @submit.prevent="save">
                <!-- Connection type -->
                <section class="space-y-3 p-5">
                    <h2 class="font-semibold">{{ t('ui.whatsapp.connection') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            v-for="driver in (['fake', 'meta'] as const)"
                            :key="driver"
                            class="flex cursor-pointer gap-3 rounded-lg border p-3"
                            :class="form.driver === driver ? 'border-neutral-900 bg-neutral-50' : 'border-neutral-200 hover:border-neutral-300'"
                        >
                            <input v-model="form.driver" type="radio" :value="driver" class="mt-1 accent-neutral-900" />
                            <span>
                                <span class="block font-medium">{{ t(`ui.whatsapp.driver_${driver}`) }}</span>
                                <span class="block text-xs text-neutral-500">{{ t(`ui.whatsapp.driver_${driver}_hint`) }}</span>
                            </span>
                        </label>
                    </div>
                </section>

                <section class="grid gap-x-8 gap-y-4 p-5 md:grid-cols-2">
                    <div>
                        <label class="label">{{ t('ui.whatsapp.name') }} <span class="text-red-500">*</span></label>
                        <input v-model="form.name" class="input" required />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="label">{{ t('ui.whatsapp.display_phone') }}</label>
                        <input v-model="form.display_phone" class="input text-end" dir="ltr" placeholder="+966 5x xxx xxxx" />
                    </div>

                    <template v-if="form.driver === 'meta'">
                        <div>
                            <label class="label">Phone number ID <span class="text-red-500">*</span></label>
                            <input v-model="form.phone_number_id" class="input text-end" dir="ltr" />
                            <p v-if="form.errors.phone_number_id" class="mt-1 text-xs text-red-600">{{ form.errors.phone_number_id }}</p>
                        </div>
                        <div>
                            <label class="label">WhatsApp Business Account ID <span class="text-red-500">*</span></label>
                            <input v-model="form.waba_id" class="input text-end" dir="ltr" />
                            <p v-if="form.errors.waba_id" class="mt-1 text-xs text-red-600">{{ form.errors.waba_id }}</p>
                        </div>
                        <div>
                            <label class="label">
                                Access token
                                <span v-if="!channel?.has_token" class="text-red-500">*</span>
                            </label>
                            <input
                                v-model="form.access_token"
                                type="password"
                                class="input text-end"
                                dir="ltr"
                                autocomplete="off"
                                :placeholder="channel?.has_token ? t('ui.whatsapp.saved_secret') : ''"
                            />
                            <p v-if="form.errors.access_token" class="mt-1 text-xs text-red-600">{{ form.errors.access_token }}</p>
                        </div>
                        <div>
                            <label class="label">App secret</label>
                            <input
                                v-model="form.app_secret"
                                type="password"
                                class="input text-end"
                                dir="ltr"
                                autocomplete="off"
                                :placeholder="channel?.has_secret ? t('ui.whatsapp.saved_secret') : t('ui.whatsapp.app_secret_hint')"
                            />
                        </div>
                    </template>
                </section>

                <!-- Behaviour -->
                <section class="grid gap-x-8 gap-y-4 p-5 md:grid-cols-2">
                    <div>
                        <label class="label">{{ t('ui.whatsapp.country_code') }}</label>
                        <div class="flex items-center gap-1" dir="ltr">
                            <span class="text-neutral-400">+</span>
                            <input v-model="form.default_country_code" class="input w-24" />
                        </div>
                        <p class="mt-1 text-xs text-neutral-500">{{ t('ui.whatsapp.country_code_hint') }}</p>
                        <p v-if="form.errors.default_country_code" class="mt-1 text-xs text-red-600">{{ form.errors.default_country_code }}</p>
                    </div>
                    <div>
                        <label class="label">{{ t('ui.whatsapp.default_owner') }}</label>
                        <select v-model="form.default_owner_id" class="input">
                            <option :value="null">{{ t('ui.inbox.nobody') }}</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
                        </select>
                        <p class="mt-1 text-xs text-neutral-500">{{ t('ui.whatsapp.default_owner_hint') }}</p>
                    </div>
                    <label class="flex items-center gap-2">
                        <input v-model="form.auto_create_lead" type="checkbox" class="size-4 accent-neutral-900" />
                        {{ t('ui.whatsapp.auto_create_lead') }}
                    </label>
                    <label class="flex items-center gap-2">
                        <input v-model="form.is_active" type="checkbox" class="size-4 accent-neutral-900" />
                        {{ t('ui.whatsapp.active') }}
                    </label>
                </section>
            </form>

            <div class="space-y-6">
                <!-- Webhook -->
                <div v-if="form.driver === 'meta'" class="card space-y-3 p-4">
                    <h2 class="font-semibold">{{ t('ui.whatsapp.webhook') }}</h2>
                    <p class="text-xs text-neutral-500">{{ t('ui.whatsapp.webhook_hint') }}</p>
                    <div class="flex items-center gap-2">
                        <code class="flex-1 truncate rounded bg-neutral-100 px-2 py-1.5 text-xs" dir="ltr">{{ webhook.central_url }}</code>
                        <button type="button" class="btn-secondary h-8" @click="copyWebhook">
                            <Icon :name="copied ? 'check' : 'file-plus'" :size="14" />
                        </button>
                    </div>
                    <p class="text-xs" :class="webhook.verify_token_set ? 'text-green-700' : 'text-amber-700'">
                        {{ webhook.verify_token_set ? t('ui.whatsapp.verify_set') : t('ui.whatsapp.verify_missing') }}
                    </p>
                    <p class="text-xs text-neutral-400" dir="ltr">Graph API {{ webhook.graph_version }} · messages</p>
                </div>

                <!-- Demo -->
                <form v-if="channel?.driver === 'fake' && form.driver === 'fake'" class="card space-y-3 p-4" @submit.prevent="simulate">
                    <h2 class="font-semibold">{{ t('ui.whatsapp.simulate') }}</h2>
                    <p class="text-xs text-neutral-500">{{ t('ui.whatsapp.simulate_hint') }}</p>
                    <input v-model="simulation.phone" class="input text-end" dir="ltr" :placeholder="t('ui.inbox.phone')" />
                    <input v-model="simulation.name" class="input" :placeholder="t('ui.whatsapp.customer_name')" />
                    <textarea v-model="simulation.body" rows="2" class="input h-auto py-2" />
                    <p v-if="simulation.errors.phone || simulation.errors.body" class="text-xs text-red-600">{{ simulation.errors.phone ?? simulation.errors.body }}</p>
                    <button type="submit" class="btn-secondary w-full justify-center" :disabled="simulation.processing">
                        <Icon name="send" :size="14" class="rtl:-scale-x-100" />
                        {{ t('ui.whatsapp.simulate_send') }}
                    </button>
                </form>

                <!-- Templates -->
                <div v-if="channel" class="card">
                    <div class="flex items-center justify-between border-b border-neutral-200 px-4 py-3">
                        <h2 class="font-semibold">{{ t('ui.whatsapp.templates') }}</h2>
                        <button type="button" class="btn-ghost h-7" :disabled="syncing" @click="syncTemplates">
                            <Icon name="refresh" :size="14" :class="syncing ? 'animate-spin' : ''" />
                            {{ t('ui.whatsapp.sync') }}
                        </button>
                    </div>
                    <ul class="divide-y divide-neutral-100">
                        <li v-for="template in templates" :key="template.id" class="px-4 py-2.5">
                            <p class="flex items-center justify-between gap-2">
                                <span class="font-medium" dir="ltr">{{ template.name }}</span>
                                <span class="text-[11px] text-neutral-400">{{ template.language }} · {{ template.status }}</span>
                            </p>
                            <p class="line-clamp-2 text-xs text-neutral-500">{{ template.body }}</p>
                        </li>
                        <li v-if="templates.length === 0" class="px-4 py-6 text-center text-neutral-400">{{ t('ui.inbox.no_templates') }}</li>
                    </ul>
                </div>
            </div>
        </div>
    </AppShell>
</template>
