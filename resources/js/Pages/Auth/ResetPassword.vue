<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';

const props = defineProps<{ token: string; email: string; invite: boolean }>();

const page = usePage<SharedProps>();
const t = useT();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
    invite: props.invite,
});

const title = computed(() => (props.invite ? t('ui.password.invite_title', { company: page.props.tenant?.name ?? page.props.app.name }) : t('ui.password.reset_title')));

function submit(): void {
    form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head :title="title" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-neutral-50 p-4">
        <span class="mb-4 grid size-11 place-items-center rounded-xl bg-neutral-900 text-lg font-bold text-white">D</span>
        <h1 class="mb-2 text-lg font-semibold">{{ title }}</h1>
        <p class="mb-6 max-w-sm text-center text-neutral-500">{{ invite ? t('ui.password.invite_hint') : t('ui.password.reset_hint') }}</p>

        <form class="card w-full max-w-sm space-y-4 p-6 shadow-sm" @submit.prevent="submit">
            <div>
                <label for="email" class="label">{{ t('ui.login.email') }}</label>
                <input id="email" v-model="form.email" type="email" dir="ltr" class="input text-end" autocomplete="username" required :readonly="invite && !!email" />
                <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
            </div>
            <div>
                <label for="password" class="label">{{ t('ui.password.new') }}</label>
                <input id="password" v-model="form.password" type="password" dir="ltr" class="input text-end" autocomplete="new-password" required autofocus />
                <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="password_confirmation" class="label">{{ t('ui.password.confirm') }}</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" dir="ltr" class="input text-end" autocomplete="new-password" required />
            </div>

            <button type="submit" class="btn-primary w-full" :disabled="form.processing">{{ invite ? t('ui.password.start') : t('ui.password.save') }}</button>
            <Link v-if="!invite" href="/forgot-password" class="block text-center text-xs text-neutral-500 hover:underline">{{ t('ui.password.new_link') }}</Link>
        </form>
    </div>
</template>
