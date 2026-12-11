<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import Icon from '@/Components/Icon.vue';
import Indicator from '@/Components/Indicator.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { initials, timeAgo } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { SharedProps } from '@/types';

const props = defineProps<{
    users: { id: number; name: string; email: string; is_active: boolean; roles: string[]; created_at: string | null }[];
    roles: { value: string; label: string }[];
}>();

const page = usePage<SharedProps>();
const t = useT();

const roleLabels = computed(() => Object.fromEntries(props.roles.map((role) => [role.value, role.label])));
</script>

<template>
    <AppShell :title="t('ui.users.title')">
        <template #actions>
            <Link href="/app/settings/users/new" class="btn-primary">
                <Icon name="plus" :size="14" />
                {{ t('ui.users.add') }}
            </Link>
        </template>

        <div class="card overflow-hidden">
            <div class="flex h-10 items-center gap-4 border-b border-neutral-200 bg-neutral-50 px-4 text-xs text-neutral-500">
                <span class="flex-[2]">{{ t('ui.users.name') }}</span>
                <span class="hidden flex-[2] md:block">{{ t('ui.users.roles') }}</span>
                <span class="w-24">{{ t('ui.users.status') }}</span>
                <span class="hidden w-28 text-end lg:block">{{ t('ui.users.since') }}</span>
            </div>
            <Link
                v-for="user in users"
                :key="user.id"
                :href="`/app/settings/users/${user.id}`"
                class="flex h-14 items-center gap-4 border-b border-neutral-100 px-4 last:border-b-0 hover:bg-neutral-50"
            >
                <span class="flex min-w-0 flex-[2] items-center gap-3">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-neutral-200 text-xs font-semibold">{{ initials(user.name) }}</span>
                    <span class="min-w-0">
                        <span class="block truncate font-medium">{{ user.name }}</span>
                        <span class="block truncate text-xs text-neutral-500" dir="ltr">{{ user.email }}</span>
                    </span>
                </span>
                <span class="hidden flex-[2] flex-wrap gap-1 md:flex">
                    <span v-for="role in user.roles" :key="role" class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs">{{ roleLabels[role] ?? role }}</span>
                </span>
                <span class="w-24">
                    <Indicator :label="user.is_active ? t('ui.users.active') : t('ui.users.inactive')" :color="user.is_active ? 'green' : 'gray'" />
                </span>
                <span class="hidden w-28 text-end text-xs text-neutral-400 lg:block">{{ timeAgo(user.created_at, page.props.app.locale) }}</span>
            </Link>
        </div>
    </AppShell>
</template>
