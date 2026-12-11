<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';

const page = usePage<SharedProps>();
const t = useT();
const form = useForm({ email: '' });

function submit(): void {
    form.post('/forgot-password', { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('ui.password.forgot_title')" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-neutral-50 p-4">
        <span class="mb-4 grid size-11 place-items-center rounded-xl bg-neutral-900 text-lg font-bold text-white">D</span>
        <h1 class="mb-2 text-lg font-semibold">{{ t('ui.password.forgot_title') }}</h1>
        <p class="mb-6 max-w-sm text-center text-neutral-500">{{ t('ui.password.forgot_hint') }}</p>

        <p v-if="page.props.flash.success" class="mb-4 w-full max-w-sm rounded-md bg-green-50 px-3 py-2 text-green-800">{{ page.props.flash.success }}</p>

        <form class="card w-full max-w-sm space-y-4 p-6 shadow-sm" @submit.prevent="submit">
            <div>
                <label for="email" class="label">{{ t('ui.login.email') }}</label>
                <input id="email" v-model="form.email" type="email" dir="ltr" class="input text-end" autocomplete="username" required autofocus />
                <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
            </div>

            <button type="submit" class="btn-primary w-full" :disabled="form.processing">{{ t('ui.password.send_link') }}</button>
            <Link href="/login" class="block text-center text-xs text-neutral-500 hover:underline">{{ t('ui.password.back_to_login') }}</Link>
        </form>
    </div>
</template>
