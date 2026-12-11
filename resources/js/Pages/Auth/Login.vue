<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';

const page = usePage<SharedProps>();
const t = useT();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head :title="t('ui.login.title')" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-neutral-50 p-4">
        <span class="mb-4 grid size-11 place-items-center rounded-xl bg-neutral-900 text-lg font-bold text-white">D</span>
        <h1 class="mb-6 text-lg font-semibold">{{ t('ui.login.heading', { company: page.props.tenant?.name ?? page.props.app.name }) }}</h1>

        <p v-if="page.props.flash.success" class="mb-4 w-full max-w-sm rounded-md bg-green-50 px-3 py-2 text-green-800">{{ page.props.flash.success }}</p>

        <form class="card w-full max-w-sm space-y-4 p-6 shadow-sm" @submit.prevent="submit">
            <div>
                <label for="email" class="label">{{ t('ui.login.email') }}</label>
                <input id="email" v-model="form.email" type="email" dir="ltr" class="input text-end" autocomplete="username" required autofocus />
                <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
            </div>

            <div>
                <label for="password" class="label">{{ t('ui.login.password') }}</label>
                <input id="password" v-model="form.password" type="password" dir="ltr" class="input text-end" autocomplete="current-password" required />
                <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">{{ form.errors.password }}</p>
            </div>

            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-neutral-600">
                    <input v-model="form.remember" type="checkbox" class="size-4 accent-neutral-900" />
                    {{ t('ui.login.remember') }}
                </label>
                <Link href="/forgot-password" class="text-xs text-neutral-500 hover:text-neutral-900 hover:underline">{{ t('ui.login.forgot') }}</Link>
            </div>

            <button type="submit" class="btn-primary w-full" :disabled="form.processing">{{ t('ui.login.submit') }}</button>
        </form>
    </div>
</template>
