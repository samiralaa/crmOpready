<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import TemplatePicker from '@/Messaging/TemplatePicker.vue';
import { fullDate, initials, timeAgo } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { ActiveConversation, ChannelSummary, ChatMessage, ConversationItem, SharedProps, WhatsAppTemplate } from '@/types';

type View = 'mine' | 'unassigned' | 'all' | 'closed';

const props = defineProps<{
    channel: ChannelSummary | null;
    view: View;
    q: string;
    counts: { mine: number; unassigned: number; all: number };
    conversations: ConversationItem[];
    active: ActiveConversation | null;
    draft: string | null;
    templates: WhatsAppTemplate[];
    users: { id: number; name: string }[];
    can: { assign_others: boolean; settings: boolean; ai: boolean };
}>();

const page = usePage<SharedProps>();
const t = useT();
const locale = computed(() => page.props.app.locale);
const me = computed(() => page.props.auth.user?.id ?? 0);

const views = computed<{ key: View; label: string; count: number | null }[]>(() => [
    { key: 'mine', label: t('ui.inbox.mine'), count: props.counts.mine },
    { key: 'unassigned', label: t('ui.inbox.unassigned'), count: props.counts.unassigned },
    { key: 'all', label: t('ui.inbox.all'), count: props.counts.all },
    { key: 'closed', label: t('ui.inbox.closed'), count: null },
]);

const search = ref(props.q);
const newChatOpen = ref(false);
const newPhone = ref('');
const partial = ['conversations', 'counts', 'active', 'inbox_unread'];

function go(params: { view?: View; c?: number | null; q?: string }): void {
    const query = {
        view: params.view ?? props.view,
        q: (params.q ?? search.value) || undefined,
        c: params.c === null ? undefined : (params.c ?? props.active?.id),
    };

    router.get('/app/inbox', query, { preserveState: true, preserveScroll: true, replace: true, only: [...partial, 'view', 'q', 'draft'] });
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => go({ q: value, c: null }), 300);
});

// Live updates: refresh the list and the open chat every few seconds.
let poll: ReturnType<typeof setInterval> | undefined;

function closePopovers(): void {
    newChatOpen.value = false;
}

onMounted(() => {
    window.addEventListener('click', closePopovers);
    poll = setInterval(() => {
        if (document.visibilityState === 'visible' && !composer.processing) {
            router.reload({ only: partial });
        }
    }, 5000);
    void scrollToBottom(true);
});

onBeforeUnmount(() => {
    window.removeEventListener('click', closePopovers);
    clearInterval(poll);
    clearTimeout(searchTimer);
});

// Chat
const scroller = ref<HTMLElement | null>(null);

async function scrollToBottom(force = false): Promise<void> {
    const el = scroller.value;
    const nearBottom = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120;

    await nextTick();

    if (scroller.value && (force || nearBottom)) {
        scroller.value.scrollTop = scroller.value.scrollHeight;
    }
}

watch(
    () => props.active?.id,
    () => void scrollToBottom(true),
);
watch(
    () => props.active?.messages.length,
    () => void scrollToBottom(),
);

interface DayGroup {
    day: string;
    messages: ChatMessage[];
}

const days = computed<DayGroup[]>(() => {
    const groups: DayGroup[] = [];

    for (const message of props.active?.messages ?? []) {
        const day = new Date(message.at).toLocaleDateString(locale.value, { weekday: 'long', day: 'numeric', month: 'long' });
        const last = groups[groups.length - 1];

        if (last && last.day === day) {
            last.messages.push(message);
        } else {
            groups.push({ day, messages: [message] });
        }
    }

    return groups;
});

function time(value: string): string {
    return new Date(value).toLocaleTimeString(locale.value, { hour: 'numeric', minute: '2-digit' });
}

const statusIcon: Record<string, string> = { queued: 'clock', sent: 'check', delivered: 'check-double', read: 'check-double', failed: 'alert' };

// Composer
const composer = useForm<{ body: string }>({ body: props.draft ?? '' });
const pickerOpen = ref(false);
const sendingTemplate = ref(false);

watch(
    () => props.draft,
    (draft) => {
        if (draft) {
            composer.body = draft;
        }
    },
);

function send(): void {
    const conversation = props.active;

    if (!conversation || composer.body.trim() === '' || composer.processing || !conversation.window_open) {
        return;
    }

    composer.post(`/app/inbox/${conversation.id}/messages`, {
        preserveScroll: true,
        only: [...partial, 'flash', 'errors'],
        onSuccess: () => {
            composer.reset();
            void scrollToBottom(true);
        },
    });
}

function onComposerKey(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}

function sendTemplate(templateId: number, params: string[]): void {
    if (!props.active) {
        return;
    }

    sendingTemplate.value = true;
    router.post(
        `/app/inbox/${props.active.id}/messages`,
        { template_id: templateId, params },
        {
            preserveScroll: true,
            only: [...partial, 'flash', 'errors'],
            onSuccess: () => {
                pickerOpen.value = false;
                void scrollToBottom(true);
            },
            onFinish: () => (sendingTemplate.value = false),
        },
    );
}

const templateDefaults = computed(() => [props.active?.name ?? '', page.props.tenant?.name ?? '']);

// Conversation actions
function assign(userId: number | null): void {
    if (props.active) {
        router.post(`/app/inbox/${props.active.id}/assign`, { user_id: userId }, { preserveScroll: true, only: [...partial, 'flash'] });
    }
}

function onAssignChange(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    assign(value === '' ? null : Number(value));
}

function setStatus(status: 'open' | 'closed'): void {
    if (props.active) {
        router.post(`/app/inbox/${props.active.id}/status`, { status }, { preserveScroll: true, only: [...partial, 'flash'] });
    }
}

function createLead(): void {
    if (props.active) {
        router.post(`/app/inbox/${props.active.id}/lead`, {}, { preserveScroll: true, only: [...partial, 'flash'] });
    }
}

// New chat by number

function startChat(): void {
    if (newPhone.value.trim() !== '') {
        router.get('/app/inbox/start', { phone: newPhone.value.trim() });
        newChatOpen.value = false;
        newPhone.value = '';
    }
}

// AI assistant
const analyzing = ref(false);
const insight = computed(() => props.active?.insight ?? null);
const insightStale = computed(() => !!insight.value && insight.value.last_message_id !== props.active?.last_message_id);
const temperatureStyle: Record<string, string> = {
    hot: 'bg-red-50 text-red-700',
    warm: 'bg-orange-50 text-orange-700',
    cold: 'bg-blue-50 text-blue-700',
};
const scoreBar: Record<string, string> = { hot: 'bg-red-500', warm: 'bg-orange-400', cold: 'bg-blue-400' };

function analyze(): void {
    if (!props.active || analyzing.value) {
        return;
    }

    analyzing.value = true;
    router.post(
        `/app/inbox/${props.active.id}/insight`,
        { force: !!insight.value && !insightStale.value },
        { preserveScroll: true, only: ['active', 'flash', 'errors'], onFinish: () => (analyzing.value = false) },
    );
}

function useReply(text: string): void {
    composer.body = text;
}

const windowEnds = computed(() =>
    props.active?.window_ends_at
        ? new Date(props.active.window_ends_at).toLocaleString(locale.value, { weekday: 'long', hour: 'numeric', minute: '2-digit' })
        : '',
);
</script>

<template>
    <AppShell :title="t('ui.inbox.title')">
        <template #actions>
            <span v-if="channel?.driver === 'fake'" class="rounded-full bg-amber-50 px-2.5 py-1 text-xs text-amber-800">{{ t('ui.inbox.demo_channel') }}</span>
            <span v-else-if="channel?.display_phone" class="text-xs text-neutral-500" dir="ltr">{{ channel.display_phone }}</span>
            <Link v-if="can.settings" href="/app/settings/whatsapp" class="btn-secondary">
                <Icon name="settings" :size="14" />
                {{ t('ui.inbox.settings') }}
            </Link>
            <div class="relative">
                <button type="button" class="btn-primary" :disabled="!channel" @click.stop="newChatOpen = !newChatOpen">
                    <Icon name="plus" :size="14" />
                    {{ t('ui.inbox.new_chat') }}
                </button>
                <form v-if="newChatOpen" class="card absolute end-0 top-10 z-40 w-72 space-y-2 p-3 shadow-lg" @click.stop @submit.prevent="startChat">
                    <label class="label">{{ t('ui.inbox.phone') }}</label>
                    <input v-model="newPhone" class="input" dir="ltr" placeholder="05xxxxxxxx" autofocus />
                    <button type="submit" class="btn-primary w-full justify-center">{{ t('ui.inbox.open_chat') }}</button>
                </form>
            </div>
        </template>

        <template #sidebar>
            <div class="mb-3 flex h-8 items-center gap-2 rounded-md bg-neutral-100 px-2.5">
                <Icon name="search" :size="14" class="text-neutral-400" />
                <input v-model="search" class="w-full bg-transparent outline-none" :placeholder="t('ui.inbox.search')" />
            </div>
            <nav class="space-y-0.5">
                <button
                    v-for="item in views"
                    :key="item.key"
                    type="button"
                    class="flex h-8 w-full items-center justify-between rounded-md px-2 text-start"
                    :class="view === item.key ? 'bg-neutral-100 font-medium' : 'text-neutral-700 hover:bg-neutral-50'"
                    @click="go({ view: item.key, c: null })"
                >
                    {{ item.label }}
                    <span v-if="item.count" class="rounded-full bg-green-600 px-1.5 text-[11px] font-semibold text-white">{{ item.count }}</span>
                </button>
            </nav>
            <p class="mt-6 px-2 text-xs leading-5 text-neutral-400">{{ t('ui.inbox.window_hint') }}</p>
        </template>

        <!-- Not set up yet -->
        <div v-if="!channel" class="card grid place-items-center gap-3 px-6 py-16 text-center">
            <span class="grid size-12 place-items-center rounded-full bg-green-50 text-green-600"><Icon name="whatsapp" :size="24" /></span>
            <p class="font-medium">{{ t('ui.inbox.not_setup') }}</p>
            <p class="max-w-md text-neutral-500">{{ t('ui.inbox.not_setup_hint') }}</p>
            <Link v-if="can.settings" href="/app/settings/whatsapp" class="btn-primary">{{ t('ui.inbox.setup') }}</Link>
        </div>

        <div v-else class="card flex h-[calc(100vh-9.5rem)] min-h-[480px] overflow-hidden">
            <!-- Conversations -->
            <div class="flex w-full shrink-0 flex-col border-e border-neutral-200 md:w-72 xl:w-80" :class="active ? 'hidden md:flex' : 'flex'">
                <div class="flex-1 overflow-y-auto">
                    <button
                        v-for="conversation in conversations"
                        :key="conversation.id"
                        type="button"
                        class="flex w-full gap-3 border-b border-neutral-100 px-3 py-3 text-start hover:bg-neutral-50"
                        :class="active?.id === conversation.id ? 'bg-neutral-100' : ''"
                        @click="go({ c: conversation.id })"
                    >
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-green-100 text-xs font-semibold text-green-800">{{ initials(conversation.name) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="flex-1 truncate" :class="conversation.unread ? 'font-semibold' : 'font-medium'">{{ conversation.name }}</span>
                                <span class="shrink-0 text-[11px]" :class="conversation.unread ? 'text-green-700' : 'text-neutral-400'">{{ timeAgo(conversation.last_message_at, locale) }}</span>
                            </span>
                            <span class="mt-0.5 flex items-center gap-2">
                                <span class="flex-1 truncate text-xs text-neutral-500">{{ conversation.preview }}</span>
                                <span v-if="conversation.unread" class="grid h-4 min-w-4 place-items-center rounded-full bg-green-600 px-1 text-[10px] font-semibold text-white">{{ conversation.unread }}</span>
                            </span>
                            <span v-if="conversation.assignee && conversation.assignee.id !== me" class="mt-1 flex items-center gap-1 text-[11px] text-neutral-400">
                                <Icon name="user" :size="11" />
                                {{ conversation.assignee.name }}
                            </span>
                        </span>
                    </button>
                    <p v-if="conversations.length === 0" class="px-4 py-10 text-center text-neutral-400">{{ t('ui.inbox.empty_list') }}</p>
                </div>
            </div>

            <!-- Chat -->
            <div v-if="active" class="flex min-w-0 flex-1 flex-col">
                <div class="flex items-center gap-3 border-b border-neutral-200 px-4 py-2.5">
                    <button type="button" class="btn-ghost size-8 px-0 md:hidden" @click="go({ c: null })">
                        <Icon name="arrow-forward" class="ltr:rotate-180" />
                    </button>
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-green-100 text-xs font-semibold text-green-800">{{ initials(active.name) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ active.name }}</p>
                        <p class="text-xs text-neutral-500" dir="ltr">{{ active.phone }}</p>
                    </div>

                    <select v-if="can.assign_others" class="input h-8 w-40" :value="active.assigned_to ?? ''" @change="onAssignChange">
                        <option value="">{{ t('ui.inbox.nobody') }}</option>
                        <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
                    </select>
                    <button v-else-if="active.assigned_to === null" type="button" class="btn-secondary" @click="assign(me)">{{ t('ui.inbox.take') }}</button>
                    <button v-else-if="active.assigned_to === me" type="button" class="btn-ghost" @click="assign(null)">{{ t('ui.inbox.release') }}</button>

                    <button v-if="can.ai" type="button" class="btn-secondary" :disabled="analyzing" :title="t('ui.ai.analyze')" @click="analyze">
                        <Icon name="sparkles" :size="14" class="text-violet-600" :class="analyzing ? 'animate-pulse' : ''" />
                        <span class="hidden 2xl:inline">{{ analyzing ? t('ui.ai.analyzing') : t('ui.ai.analyze') }}</span>
                    </button>
                    <button v-if="active.status === 'open'" type="button" class="btn-secondary" @click="setStatus('closed')">
                        <Icon name="check" :size="14" />
                        {{ t('ui.inbox.close') }}
                    </button>
                    <button v-else type="button" class="btn-secondary" @click="setStatus('open')">{{ t('ui.inbox.reopen') }}</button>
                </div>

                <div ref="scroller" class="flex-1 overflow-y-auto bg-[#f5f2ec] px-4 py-3">
                    <template v-for="group in days" :key="group.day">
                        <p class="my-3 text-center">
                            <span class="rounded-md bg-white/80 px-2.5 py-1 text-[11px] text-neutral-500 shadow-sm">{{ group.day }}</span>
                        </p>
                        <div v-for="message in group.messages" :key="message.id" class="mb-1.5 flex" :class="message.direction === 'out' ? 'justify-end' : 'justify-start'">
                            <div
                                class="max-w-[75%] rounded-lg px-3 py-1.5 shadow-sm"
                                :class="message.direction === 'out' ? (message.status === 'failed' ? 'bg-red-50' : 'bg-[#dcf8c6]') : 'bg-white'"
                            >
                                <p v-if="message.template" class="mb-1 flex items-center gap-1 text-[11px] text-neutral-500">
                                    <Icon name="template" :size="11" />
                                    {{ t('ui.inbox.template_label', { name: message.template }) }}
                                </p>

                                <a v-if="message.type === 'image' && message.media_url" :href="message.media_url" target="_blank" class="mb-1 block">
                                    <img :src="message.media_url" alt="" class="max-h-64 rounded-md" loading="lazy" />
                                </a>
                                <audio v-else-if="message.type === 'audio' && message.media_url" :src="message.media_url" controls class="mb-1 h-9" />
                                <a
                                    v-else-if="message.media_url"
                                    :href="message.media_url"
                                    target="_blank"
                                    class="mb-1 flex items-center gap-2 rounded-md bg-black/5 px-2 py-1.5 text-sm hover:bg-black/10"
                                >
                                    <Icon :name="message.type === 'video' ? 'image' : 'paperclip'" :size="14" />
                                    {{ message.media_name ?? t('ui.inbox.attachment') }}
                                </a>
                                <p v-if="message.type === 'location'" class="flex items-center gap-1"><Icon name="map-pin" :size="14" /> {{ message.body }}</p>
                                <p v-else-if="message.body" class="break-words whitespace-pre-line">{{ message.body }}</p>
                                <p v-else-if="message.type === 'unsupported'" class="text-neutral-400 italic">{{ t('ui.inbox.unsupported') }}</p>

                                <p class="mt-0.5 flex items-center justify-end gap-1 text-[10px] text-neutral-500">
                                    <span v-if="message.direction === 'out' && message.sender">{{ message.sender }} ·</span>
                                    <span :title="fullDate(message.at, locale)">{{ time(message.at) }}</span>
                                    <Icon
                                        v-if="message.direction === 'out'"
                                        :name="statusIcon[message.status] ?? 'clock'"
                                        :size="13"
                                        :class="message.status === 'read' ? 'text-sky-500' : message.status === 'failed' ? 'text-red-600' : ''"
                                    />
                                </p>
                                <p v-if="message.error" class="mt-1 text-xs text-red-700">{{ message.error }}</p>
                            </div>
                        </div>
                    </template>
                    <p v-if="active.messages.length === 0" class="py-10 text-center text-neutral-500">{{ t('ui.inbox.no_messages') }}</p>
                </div>

                <!-- Composer -->
                <div class="border-t border-neutral-200 p-3">
                    <div v-if="insight && insight.replies.length && active.window_open" class="mb-2 flex items-center gap-2 overflow-x-auto pb-1">
                        <span class="flex shrink-0 items-center gap-1 text-[11px] text-violet-700">
                            <Icon name="sparkles" :size="12" />
                            {{ t('ui.ai.suggested') }}
                        </span>
                        <button
                            v-for="(reply, index) in insight.replies"
                            :key="index"
                            type="button"
                            class="max-w-xs shrink-0 truncate rounded-full border border-violet-200 bg-violet-50 px-3 py-1 text-xs text-violet-900 hover:bg-violet-100"
                            :title="reply"
                            @click="useReply(reply)"
                        >
                            {{ reply }}
                        </button>
                    </div>
                    <div v-if="!active.window_open" class="mb-2 flex items-start gap-2 rounded-md bg-amber-50 px-3 py-2 text-amber-900">
                        <Icon name="lock" :size="14" class="mt-0.5" />
                        <span class="flex-1">{{ t('ui.inbox.window_closed') }}</span>
                        <button type="button" class="btn-secondary h-7" @click="pickerOpen = true">{{ t('ui.inbox.send_template') }}</button>
                    </div>
                    <div class="flex items-end gap-2">
                        <button type="button" class="btn-ghost size-9 px-0" :title="t('ui.inbox.send_template')" @click="pickerOpen = true">
                            <Icon name="template" />
                        </button>
                        <textarea
                            v-model="composer.body"
                            rows="1"
                            class="input max-h-40 min-h-9 flex-1 resize-none py-2"
                            :placeholder="active.window_open ? t('ui.inbox.type') : t('ui.inbox.type_disabled')"
                            :disabled="!active.window_open"
                            @keydown="onComposerKey"
                        />
                        <button type="button" class="btn-primary size-9 px-0" :disabled="!active.window_open || composer.processing || composer.body.trim() === ''" @click="send">
                            <Icon name="send" :size="15" class="rtl:-scale-x-100" />
                        </button>
                    </div>
                    <p v-if="composer.errors.body" class="mt-1 text-xs text-red-600">{{ composer.errors.body }}</p>
                    <p v-else-if="active.window_open && windowEnds" class="mt-1 text-[11px] text-neutral-400">{{ t('ui.inbox.window_open', { time: windowEnds }) }}</p>
                </div>
            </div>

            <div v-else class="hidden flex-1 place-items-center bg-neutral-50 text-neutral-400 md:grid">
                <div class="text-center">
                    <Icon name="whatsapp" :size="36" class="mx-auto mb-2 text-neutral-300" />
                    {{ t('ui.inbox.pick') }}
                </div>
            </div>

            <!-- Customer -->
            <aside v-if="active" class="hidden w-64 shrink-0 space-y-4 overflow-y-auto border-s border-neutral-200 p-4 lg:block xl:w-72">
                <div v-if="can.ai" class="rounded-lg border border-violet-200 bg-violet-50/40 p-3">
                    <div class="mb-2 flex items-center justify-between">
                        <p class="flex items-center gap-1.5 font-medium text-violet-900">
                            <Icon name="sparkles" :size="14" />
                            {{ t('ui.ai.title') }}
                        </p>
                        <button v-if="insight" type="button" class="text-[11px] text-violet-700 hover:underline" :disabled="analyzing" @click="analyze">
                            {{ analyzing ? t('ui.ai.analyzing') : t('ui.ai.refresh') }}
                        </button>
                    </div>

                    <template v-if="insight">
                        <div class="mb-2 flex items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="temperatureStyle[insight.temperature]">{{ t(`ui.ai.${insight.temperature}`) }}</span>
                            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-200" dir="ltr">
                                <div class="h-full rounded-full" :class="scoreBar[insight.temperature]" :style="{ width: `${insight.score}%` }" />
                            </div>
                            <span class="text-xs font-semibold tabular-nums">{{ insight.score }}%</span>
                        </div>
                        <p class="mb-2 leading-6">{{ insight.summary }}</p>
                        <ul v-if="insight.key_points.length" class="mb-2 list-disc space-y-0.5 ps-4 text-xs text-neutral-600">
                            <li v-for="point in insight.key_points" :key="point">{{ point }}</li>
                        </ul>
                        <p v-if="insight.next_step" class="mb-2 rounded-md bg-white px-2 py-1.5 text-xs">
                            <span class="font-medium">{{ t('ui.ai.next_step') }}:</span>
                            {{ insight.next_step }}
                        </p>
                        <p v-if="insight.reasons.length" class="text-[11px] text-neutral-500">{{ t('ui.ai.why') }}: {{ insight.reasons.join('، ') }}</p>
                        <p v-if="insightStale" class="mt-2 text-[11px] text-amber-700">{{ t('ui.ai.stale') }}</p>
                        <p class="mt-2 text-[10px] text-neutral-400">
                            {{ timeAgo(insight.at, locale) }}
                            <span v-if="insight.model === 'demo'">— {{ t('ui.ai.demo') }}</span>
                        </p>
                    </template>

                    <template v-else>
                        <p class="mb-3 text-xs leading-5 text-neutral-600">{{ t('ui.ai.intro') }}</p>
                        <button type="button" class="btn-primary w-full justify-center" :disabled="analyzing" @click="analyze">
                            <Icon name="sparkles" :size="14" />
                            {{ analyzing ? t('ui.ai.analyzing') : t('ui.ai.analyze') }}
                        </button>
                    </template>
                </div>

                <div>
                    <p class="mb-2 text-[11px] font-medium tracking-wide text-neutral-400">{{ t('ui.inbox.customer') }}</p>
                    <Link v-for="link in active.links" :key="link.href" :href="link.href" class="mb-2 block rounded-md border border-neutral-200 px-3 py-2 hover:bg-neutral-50">
                        <span class="block text-[11px] text-neutral-500">{{ link.label }}</span>
                        <span class="block truncate font-medium">{{ link.title }}</span>
                    </Link>
                    <p v-if="active.links.length === 0" class="mb-2 text-neutral-500">{{ t('ui.inbox.unknown_customer') }}</p>
                    <button v-if="active.can_create_lead" type="button" class="btn-secondary w-full justify-center" @click="createLead">
                        <Icon name="plus" :size="14" />
                        {{ t('ui.inbox.create_lead') }}
                    </button>
                </div>
                <div>
                    <p class="mb-1 text-[11px] font-medium tracking-wide text-neutral-400">{{ t('ui.inbox.window') }}</p>
                    <p :class="active.window_open ? 'text-green-700' : 'text-neutral-500'">
                        {{ active.window_open ? t('ui.inbox.window_open', { time: windowEnds }) : t('ui.inbox.window_closed_short') }}
                    </p>
                </div>
            </aside>
        </div>

        <TemplatePicker
            v-if="pickerOpen && active"
            :templates="templates"
            :sending="sendingTemplate"
            :defaults="templateDefaults"
            @send="sendTemplate"
            @close="pickerOpen = false"
        />
    </AppShell>
</template>
