<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';

const props = defineProps<{
    user: { id: number; name: string; email: string; is_active: boolean; roles: string[] } | null;
    roles: { value: string; label: string }[];
}>();

const t = useT();

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    password: '',
    invite: props.user === null,
    is_active: props.user?.is_active ?? true,
    roles: [...(props.user?.roles ?? [])] as string[],
});

const title = computed(() => props.user?.name ?? t('ui.users.add'));

function toggleRole(role: string): void {
    form.roles = form.roles.includes(role) ? form.roles.filter((r) => r !== role) : [...form.roles, role];
}

const inviting = ref(false);

function sendInvite(): void {
    if (props.user) {
        inviting.value = true;
        router.post(`/app/settings/users/${props.user.id}/invite`, {}, { preserveScroll: true, onFinish: () => (inviting.value = false) });
    }
}

function submit(): void {
    if (props.user) {
        form.put(`/app/settings/users/${props.user.id}`);
    } else {
        form.post('/app/settings/users');
    }
}
</script>

<template>
    <AppShell :title="title">
        <template #title>
            <div class="min-w-0">
                <Link href="/app/settings/users" class="text-xs text-neutral-500 hover:underline">{{ t('ui.users.title') }}</Link>
                <h1 class="truncate text-xl font-semibold">{{ title }}</h1>
            </div>
        </template>

        <template #actions>
            <button v-if="user && user.is_active" type="button" class="btn-secondary" :disabled="inviting" @click="sendInvite">
                <Icon name="send" :size="14" class="rtl:-scale-x-100" />
                {{ t('ui.users.send_invite') }}
            </button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="submit">{{ t('ui.form.save') }}</button>
        </template>

        <form class="card max-w-3xl divide-y divide-neutral-200" @submit.prevent="submit">
            <section class="grid gap-x-8 gap-y-4 p-5 md:grid-cols-2">
                <div>
                    <label for="name" class="label">{{ t('ui.users.name') }} <span class="text-red-500">*</span></label>
                    <input id="name" v-model="form.name" class="input" required />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label for="email" class="label">{{ t('ui.login.email') }} <span class="text-red-500">*</span></label>
                    <input id="email" v-model="form.email" type="email" dir="ltr" class="input text-end" required />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                </div>
                <label v-if="!user" class="flex items-start gap-2 rounded-md bg-neutral-50 p-3 md:col-span-2">
                    <input v-model="form.invite" type="checkbox" class="mt-0.5 size-4 accent-neutral-900" />
                    <span>
                        <span class="block font-medium">{{ t('ui.users.invite') }}</span>
                        <span class="block text-xs text-neutral-500">{{ t('ui.users.invite_hint') }}</span>
                    </span>
                </label>
                <div v-if="user || !form.invite">
                    <label for="password" class="label">
                        {{ t('ui.login.password') }}
                        <span v-if="!user" class="text-red-500">*</span>
                    </label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        dir="ltr"
                        class="input text-end"
                        autocomplete="new-password"
                        :placeholder="user ? t('ui.users.keep_password') : ''"
                    />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">{{ form.errors.password }}</p>
                </div>
                <label class="flex items-center gap-2 self-end pb-2">
                    <input v-model="form.is_active" type="checkbox" class="size-4 accent-neutral-900" />
                    {{ t('ui.users.active') }}
                </label>
            </section>

            <section class="p-5">
                <h2 class="mb-3 text-sm font-semibold">{{ t('ui.users.roles') }}</h2>
                <div class="grid gap-2 sm:grid-cols-3">
                    <label
                        v-for="role in roles"
                        :key="role.value"
                        class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2"
                        :class="form.roles.includes(role.value) ? 'border-neutral-900 bg-neutral-50' : 'border-neutral-200'"
                    >
                        <input type="checkbox" class="size-4 accent-neutral-900" :checked="form.roles.includes(role.value)" @change="toggleRole(role.value)" />
                        {{ role.label }}
                    </label>
                </div>
                <p v-if="form.errors.roles" class="mt-2 text-xs text-red-600">{{ form.errors.roles }}</p>
            </section>
        </form>
    </AppShell>
</template>
