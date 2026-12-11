<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import Icon from '@/Components/Icon.vue';
import Indicator from '@/Components/Indicator.vue';
import { initials, timeAgo } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { IndicatorData, SharedProps } from '@/types';

defineProps<{
    title?: string;
    indicator?: IndicatorData | null;
}>();

const page = usePage<SharedProps>();
const t = useT();

const sidebarOpen = ref(false);
const userMenuOpen = ref(false);
const bellOpen = ref(false);
const paletteOpen = ref(false);
const paletteQuery = ref('');
const paletteIndex = ref(0);
const paletteInput = ref<HTMLInputElement | null>(null);

const user = computed(() => page.props.auth.user);
const menu = computed(() => page.props.menu ?? []);
const flash = computed(() => page.props.flash);
const path = computed(() => page.url.split('?')[0] ?? '');

function isActiveWorkspace(href: string, items: { href: string }[]): boolean {
    return path.value === href || items.some((item) => path.value === item.href || path.value.startsWith(`${item.href}/`));
}

// Awesome bar (Ctrl+K / Ctrl+G): jump to a workspace, a list, or a new record.
interface PaletteEntry {
    label: string;
    hint: string;
    href: string;
}

const paletteEntries = computed<PaletteEntry[]>(() => {
    const entries: PaletteEntry[] = [{ label: t('ui.nav.home'), hint: t('ui.palette.workspace'), href: '/app' }];

    for (const section of menu.value) {
        entries.push({ label: section.label, hint: t('ui.palette.workspace'), href: section.href });

        for (const item of section.items) {
            entries.push({ label: item.label, hint: item.doctype ? t('ui.palette.list') : section.label, href: item.href });

            if (item.doctype) {
                entries.push({ label: t('ui.palette.new', { label: item.label }), hint: t('ui.palette.create'), href: `${item.href}/new` });
            }
        }
    }

    const query = paletteQuery.value.trim().toLowerCase();

    return query === '' ? entries : entries.filter((entry) => entry.label.toLowerCase().includes(query));
});

watch(paletteQuery, () => (paletteIndex.value = 0));

async function openPalette(): Promise<void> {
    paletteOpen.value = true;
    paletteQuery.value = '';
    await nextTick();
    paletteInput.value?.focus();
}

function choose(entry: PaletteEntry | undefined): void {
    if (entry) {
        paletteOpen.value = false;
        router.visit(entry.href);
    }
}

function onPaletteKey(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        paletteIndex.value = Math.min(paletteIndex.value + 1, paletteEntries.value.length - 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        paletteIndex.value = Math.max(paletteIndex.value - 1, 0);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        choose(paletteEntries.value[paletteIndex.value]);
    } else if (event.key === 'Escape') {
        paletteOpen.value = false;
    }
}

function onGlobalKey(event: KeyboardEvent): void {
    const key = event.key.toLowerCase();

    if ((event.ctrlKey || event.metaKey) && (key === 'k' || key === 'g')) {
        event.preventDefault();
        void openPalette();
    }
}

function closeMenus(): void {
    userMenuOpen.value = false;
    bellOpen.value = false;
}

// Notifications (bell): count from the page, list fetched when opened,
// count refreshed every minute.
interface NotificationItem {
    id: string;
    title: string;
    body: string | null;
    url: string | null;
    read: boolean;
    at: string | null;
}

const unread = ref(page.props.notifications_unread ?? 0);
const notifications = ref<NotificationItem[]>([]);
const inboxUnread = computed(() => page.props.inbox_unread);
const canUseInbox = computed(() => menu.value.some((section) => section.items.some((item) => item.href === '/app/inbox')));

watch(
    () => page.props.notifications_unread,
    (value) => (unread.value = value ?? 0),
);

async function loadNotifications(): Promise<void> {
    try {
        const response = await fetch('/app/notifications', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

        if (response.ok) {
            const data = (await response.json()) as { unread: number; items: NotificationItem[] };
            unread.value = data.unread;
            notifications.value = data.items;
        }
    } catch {
        // Offline or signed out: keep what we have.
    }
}

function toggleBell(): void {
    bellOpen.value = !bellOpen.value;
    userMenuOpen.value = false;

    if (bellOpen.value) {
        void loadNotifications();
    }
}

function readAll(): void {
    router.post('/app/notifications/read', {}, { preserveScroll: true, onSuccess: () => void loadNotifications() });
}

let bellTimer: ReturnType<typeof setInterval> | undefined;

const inviteCopied = ref(false);

async function copyInvite(link: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(link);
        inviteCopied.value = true;
        setTimeout(() => (inviteCopied.value = false), 1500);
    } catch {
        // Clipboard blocked: the link stays selectable in the box.
    }
}

let stopListening: (() => void) | undefined;

onMounted(() => {
    window.addEventListener('keydown', onGlobalKey);
    window.addEventListener('click', closeMenus);
    stopListening = router.on('navigate', () => {
        sidebarOpen.value = false;
    });
    bellTimer = setInterval(() => void loadNotifications(), 60_000);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onGlobalKey);
    window.removeEventListener('click', closeMenus);
    stopListening?.();
    clearInterval(bellTimer);
});
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen bg-white">
        <!-- Navbar -->
        <header class="sticky top-0 z-30 border-b border-neutral-200 bg-white">
            <div class="mx-auto flex h-12 max-w-[1440px] items-center gap-4 px-4 lg:px-6">
                <Link href="/app" class="flex items-center gap-2">
                    <span class="grid size-7 place-items-center rounded-md bg-neutral-900 text-xs font-bold text-white">D</span>
                    <span class="hidden text-sm font-semibold sm:inline">{{ page.props.tenant?.name ?? page.props.app.name }}</span>
                </Link>

                <button
                    type="button"
                    class="ms-auto flex h-8 w-full max-w-sm items-center gap-2 rounded-md bg-neutral-100 px-2.5 text-start text-neutral-400 hover:bg-neutral-200/60"
                    @click.stop="openPalette"
                >
                    <Icon name="search" :size="14" />
                    <span class="flex-1 truncate">{{ t('ui.palette.placeholder') }}</span>
                    <kbd class="hidden rounded bg-white px-1.5 text-[11px] text-neutral-500 sm:inline" dir="ltr">Ctrl+K</kbd>
                </button>

                <Link
                    v-if="canUseInbox"
                    href="/app/inbox"
                    class="relative grid size-8 place-items-center rounded-md text-neutral-600 hover:bg-neutral-100"
                    :title="t('ui.inbox.title')"
                >
                    <Icon name="whatsapp" :size="18" />
                    <span
                        v-if="inboxUnread"
                        class="absolute -end-0.5 -top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-green-600 px-1 text-[10px] font-semibold text-white"
                    >
                        {{ inboxUnread > 99 ? '99+' : inboxUnread }}
                    </span>
                </Link>

                <div class="relative">
                    <button
                        type="button"
                        class="relative grid size-8 place-items-center rounded-md text-neutral-600 hover:bg-neutral-100"
                        :title="t('ui.notifications.title')"
                        @click.stop="toggleBell"
                    >
                        <Icon name="bell" :size="18" />
                        <span
                            v-if="unread"
                            class="absolute -end-0.5 -top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-red-500 px-1 text-[10px] font-semibold text-white"
                        >
                            {{ unread > 99 ? '99+' : unread }}
                        </span>
                    </button>

                    <div v-if="bellOpen" class="card absolute end-0 top-10 z-40 w-80 overflow-hidden shadow-lg" @click.stop>
                        <div class="flex items-center justify-between border-b border-neutral-100 px-3 py-2">
                            <p class="font-medium">{{ t('ui.notifications.title') }}</p>
                            <button v-if="unread" type="button" class="text-xs text-neutral-500 hover:text-neutral-900" @click="readAll">
                                {{ t('ui.notifications.read_all') }}
                            </button>
                        </div>
                        <ul class="max-h-96 overflow-y-auto">
                            <li v-for="item in notifications" :key="item.id">
                                <Link
                                    :href="`/app/notifications/${item.id}`"
                                    class="flex gap-2 px-3 py-2.5 hover:bg-neutral-50"
                                    :class="item.read ? 'text-neutral-500' : ''"
                                    @click="bellOpen = false"
                                >
                                    <span class="mt-1.5 size-1.5 shrink-0 rounded-full" :class="item.read ? 'bg-transparent' : 'bg-blue-500'" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate" :class="item.read ? '' : 'font-medium'">{{ item.title }}</span>
                                        <span v-if="item.body" class="line-clamp-2 block text-xs text-neutral-500">{{ item.body }}</span>
                                        <span class="block text-[11px] text-neutral-400">{{ timeAgo(item.at, page.props.app.locale) }}</span>
                                    </span>
                                </Link>
                            </li>
                            <li v-if="notifications.length === 0" class="px-3 py-6 text-center text-neutral-400">{{ t('ui.notifications.empty') }}</li>
                        </ul>
                    </div>
                </div>

                <div class="relative">
                    <button
                        type="button"
                        class="grid size-8 place-items-center rounded-full bg-neutral-200 text-xs font-semibold text-neutral-700 hover:bg-neutral-300"
                        :title="user?.name"
                        @click.stop="
                            userMenuOpen = !userMenuOpen;
                            bellOpen = false;
                        "
                    >
                        {{ initials(user?.name) }}
                    </button>

                    <div v-if="userMenuOpen" class="card absolute end-0 top-10 z-40 w-56 p-1 shadow-lg" @click.stop>
                        <div class="border-b border-neutral-100 px-3 py-2">
                            <p class="font-medium">{{ user?.name }}</p>
                            <p class="truncate text-xs text-neutral-500" dir="ltr">{{ user?.email }}</p>
                        </div>
                        <Link href="/logout" method="post" as="button" class="mt-1 flex w-full items-center gap-2 rounded-md px-3 py-1.5 text-start hover:bg-neutral-100">
                            <Icon name="log-out" :size="14" class="rtl:-scale-x-100" />
                            {{ t('ui.nav.logout') }}
                        </Link>
                    </div>
                </div>
            </div>
        </header>

        <div class="mx-auto max-w-[1440px] px-4 lg:px-6">
            <!-- Page head -->
            <div class="sticky top-12 z-20 flex min-h-16 flex-wrap items-center gap-3 bg-white py-3">
                <button type="button" class="btn-ghost size-8 px-0 lg:hidden" :aria-label="t('ui.nav.menu')" @click.stop="sidebarOpen = !sidebarOpen">
                    <Icon name="menu" />
                </button>

                <slot name="title">
                    <h1 class="truncate text-xl font-semibold">{{ title }}</h1>
                </slot>
                <Indicator v-if="indicator" :label="indicator.label" :color="indicator.color" />

                <div class="ms-auto flex items-center gap-2">
                    <slot name="actions" />
                </div>
            </div>

            <div class="flex gap-6 pb-10">
                <!-- Sidebar: workspaces by default; lists and forms put their own here -->
                <aside
                    class="w-56 shrink-0 lg:block"
                    :class="sidebarOpen ? 'fixed inset-y-0 start-0 z-40 block overflow-y-auto bg-white p-4 shadow-xl' : 'hidden'"
                >
                    <slot name="sidebar">
                        <p class="mb-2 px-2 text-[11px] font-medium tracking-wide text-neutral-400">{{ t('ui.nav.workspaces') }}</p>
                        <nav class="space-y-0.5">
                            <Link
                                href="/app"
                                class="flex h-8 items-center gap-2.5 rounded-md px-2"
                                :class="path === '/app' ? 'bg-neutral-100 font-medium' : 'text-neutral-700 hover:bg-neutral-50'"
                            >
                                <Icon name="home" />
                                {{ t('ui.nav.home') }}
                            </Link>
                            <Link
                                v-for="section in menu"
                                :key="section.key"
                                :href="section.href"
                                class="flex h-8 items-center gap-2.5 rounded-md px-2"
                                :class="isActiveWorkspace(section.href, section.items) ? 'bg-neutral-100 font-medium' : 'text-neutral-700 hover:bg-neutral-50'"
                            >
                                <Icon :name="section.icon" />
                                {{ section.label }}
                            </Link>
                        </nav>
                    </slot>
                </aside>

                <div v-if="sidebarOpen" class="fixed inset-0 z-30 bg-neutral-900/20 lg:hidden" @click="sidebarOpen = false" />

                <main class="min-w-0 flex-1">
                    <div v-if="flash.success" class="mb-4 flex items-center gap-2 rounded-md bg-green-50 px-3 py-2 text-green-800">
                        <Icon name="check" :size="14" />
                        {{ flash.success }}
                    </div>
                    <div v-if="flash.error" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-red-800">{{ flash.error }}</div>
                    <div v-if="flash.invite_link" class="mb-4 flex flex-wrap items-center gap-2 rounded-md border border-neutral-200 px-3 py-2">
                        <span class="text-xs text-neutral-500">{{ t('ui.users.invite_link') }}</span>
                        <input :value="flash.invite_link" readonly dir="ltr" class="input h-8 min-w-0 flex-1 text-xs" @focus="($event.target as HTMLInputElement).select()" />
                        <button type="button" class="btn-secondary h-8" @click="copyInvite(flash.invite_link)">
                            <Icon :name="inviteCopied ? 'check' : 'file-plus'" :size="14" />
                            {{ inviteCopied ? t('ui.users.copied') : t('ui.users.copy') }}
                        </button>
                        <a :href="`https://wa.me/?text=${encodeURIComponent(flash.invite_link)}`" target="_blank" rel="noopener" class="btn-secondary h-8">
                            <Icon name="whatsapp" :size="14" class="text-green-600" />
                            {{ t('ui.users.share_whatsapp') }}
                        </a>
                    </div>

                    <slot />
                </main>
            </div>
        </div>

        <!-- Awesome bar -->
        <div v-if="paletteOpen" class="fixed inset-0 z-50 flex items-start justify-center bg-neutral-900/20 p-4 pt-20" @click.self="paletteOpen = false">
            <div class="card w-full max-w-xl overflow-hidden shadow-2xl">
                <div class="flex items-center gap-2 border-b border-neutral-200 px-4">
                    <Icon name="search" class="text-neutral-400" />
                    <input
                        ref="paletteInput"
                        v-model="paletteQuery"
                        class="h-11 w-full bg-transparent outline-none"
                        :placeholder="t('ui.palette.placeholder')"
                        @keydown="onPaletteKey"
                    />
                </div>
                <ul class="max-h-80 overflow-y-auto p-1">
                    <li v-for="(entry, index) in paletteEntries" :key="entry.href">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between rounded-md px-3 py-2 text-start"
                            :class="index === paletteIndex ? 'bg-neutral-100' : ''"
                            @mouseenter="paletteIndex = index"
                            @click="choose(entry)"
                        >
                            <span>{{ entry.label }}</span>
                            <span class="text-xs text-neutral-400">{{ entry.hint }}</span>
                        </button>
                    </li>
                    <li v-if="paletteEntries.length === 0" class="px-3 py-2 text-neutral-400">{{ t('ui.palette.empty') }}</li>
                </ul>
            </div>
        </div>
    </div>
</template>
