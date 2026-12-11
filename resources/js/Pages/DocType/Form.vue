<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

import Icon from '@/Components/Icon.vue';
import DynamicForm from '@/DocType/DynamicForm.vue';
import FieldValue from '@/DocType/FieldValue.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { fullDate, initials, timeAgo } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Field, FormFieldValue, FormValues, HistoryEntry, IndicatorData, RecordData, Schema, SharedProps } from '@/types';

const props = defineProps<{
    schema: Schema;
    record: RecordData | null;
    history: HistoryEntry[];
}>();

const page = usePage<SharedProps>();
const t = useT();
const locale = computed(() => page.props.app.locale);

const baseUrl = computed(() => `/app/${props.schema.slug}`);
const fieldsByName = computed(() => new Map<string, Field>(props.schema.fields.map((field) => [field.name, field])));
const canEdit = computed(() => (props.record ? props.record.can.write : props.schema.abilities.create));
const menuOpen = ref(false);

function initialValues(): FormValues {
    const values: FormValues = {};

    for (const field of props.schema.fields) {
        const value = props.record ? props.record.values[field.name] : field.default;
        values[field.name] = (value ?? null) as FormFieldValue;
    }

    return values;
}

const form = useForm<FormValues>(initialValues());

const title = computed(() => (props.record ? (props.record.title ?? props.record.number) : t('ui.form.new_title', { doctype: props.schema.label })));

// "Not saved" while there are pending changes, otherwise the document status.
const indicator = computed<IndicatorData | null>(() => {
    if (!props.record || form.isDirty) {
        return { label: t('ui.form.not_saved'), color: 'orange' };
    }

    const statusField = props.schema.status_field ? fieldsByName.value.get(props.schema.status_field) : undefined;
    const option = statusField?.options.find((o) => String(o.value) === String(props.record?.values[statusField.name]));

    return option ? { label: option.label, color: option.color ?? 'gray' } : null;
});

const ownerField = computed(() => fieldsByName.value.get('owner_id'));
const ownerName = computed(() => {
    const value = form.owner_id;
    return ownerField.value?.options.find((o) => String(o.value) === String(value))?.label ?? null;
});

// Buttons from other modules (e.g. WhatsApp), shown once their data is filled in.
const recordActions = computed(() =>
    props.record
        ? props.schema.actions.filter((action) => action.when_any.length === 0 || action.when_any.some((name) => !!props.record?.values[name]))
        : [],
);

const creator = computed(() => props.history.find((entry) => entry.event === 'created')?.causer ?? null);

function update(name: string, value: unknown): void {
    form[name] = value as FormFieldValue;
}

function submit(): void {
    if (!canEdit.value || form.processing) {
        return;
    }

    // Send only fields this user may change.
    form.transform((data) =>
        Object.fromEntries(
            Object.entries(data).filter(([name]) => {
                const field = fieldsByName.value.get(name);

                return field !== undefined && !field.read_only;
            }),
        ),
    );

    if (props.record) {
        form.put(`${baseUrl.value}/${props.record.id}`, {
            preserveScroll: true,
            onSuccess: () => form.defaults(),
        });
    } else {
        form.post(baseUrl.value);
    }
}

function destroy(): void {
    menuOpen.value = false;

    if (props.record && window.confirm(t('ui.form.confirm_delete'))) {
        router.delete(`${baseUrl.value}/${props.record.id}`);
    }
}

function onKey(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();
        submit();
    }
}

function closeMenu(): void {
    menuOpen.value = false;
}

onMounted(() => {
    window.addEventListener('keydown', onKey);
    window.addEventListener('click', closeMenu);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('click', closeMenu);
});

function eventLabel(entry: HistoryEntry): string {
    return t(`ui.history.${entry.event ?? 'updated'}`);
}

function changedFields(entry: HistoryEntry): Field[] {
    return Object.keys(entry.new)
        .map((name) => fieldsByName.value.get(name))
        .filter((field): field is Field => field !== undefined);
}
</script>

<template>
    <AppShell :title="title" :indicator="indicator">
        <template #title>
            <div class="min-w-0">
                <Link :href="baseUrl" class="text-xs text-neutral-500 hover:underline">{{ schema.label }}</Link>
                <h1 class="truncate text-xl font-semibold">{{ title }}</h1>
            </div>
        </template>

        <template #actions>
            <Link v-for="action in recordActions" :key="action.key" :href="action.href.replace('{id}', String(record?.id))" class="btn-secondary">
                <Icon :name="action.icon" :size="14" :class="action.icon === 'whatsapp' ? 'text-green-600' : ''" />
                {{ action.label }}
            </Link>
            <a v-if="record && schema.print_url" :href="schema.print_url.replace('{id}', String(record.id))" target="_blank" class="btn-secondary">
                <Icon name="printer" :size="14" />
                {{ t('ui.form.print') }}
            </a>
            <div v-if="record?.can.delete" class="relative">
                <button type="button" class="btn-secondary size-8 px-0" :aria-label="t('ui.form.more')" @click.stop="menuOpen = !menuOpen">
                    <Icon name="more" />
                </button>
                <div v-if="menuOpen" class="card absolute end-0 top-10 z-30 w-44 p-1 shadow-lg" @click.stop>
                    <button type="button" class="flex w-full items-center gap-2 rounded-md px-3 py-1.5 text-start text-red-600 hover:bg-red-50" @click="destroy">
                        <Icon name="trash" :size="14" />
                        {{ t('ui.form.delete') }}
                    </button>
                </div>
            </div>

            <button v-if="canEdit" type="button" class="btn-primary" :disabled="form.processing || (record !== null && !form.isDirty)" @click="submit">
                {{ form.processing ? t('ui.form.saving') : t('ui.form.save') }}
                <kbd class="hidden text-[11px] text-neutral-400 sm:inline" dir="ltr">Ctrl+S</kbd>
            </button>
            <span v-else class="text-neutral-400">{{ t('ui.form.read_only') }}</span>
        </template>

        <template #sidebar>
            <div class="space-y-5 px-2">
                <div v-if="ownerField">
                    <p class="mb-2 text-[11px] font-medium tracking-wide text-neutral-400">{{ ownerField.label }}</p>
                    <div v-if="ownerName" class="flex items-center gap-2">
                        <span class="grid size-6 place-items-center rounded-full bg-neutral-200 text-[10px] font-semibold">{{ initials(ownerName) }}</span>
                        <span class="truncate">{{ ownerName }}</span>
                    </div>
                    <p v-else class="text-neutral-400">—</p>
                </div>

                <div v-if="record" class="space-y-2 border-t border-neutral-100 pt-4 text-xs text-neutral-500">
                    <p class="flex items-center gap-2">
                        <Icon name="list" :size="13" />
                        <span dir="ltr">{{ record.number }}</span>
                    </p>
                    <p class="flex items-center gap-2" :title="fullDate(record.created_at, locale)">
                        <Icon name="file-plus" :size="13" />
                        {{ t('ui.form.created', { who: creator ?? t('ui.history.system'), when: timeAgo(record.created_at, locale) }) }}
                    </p>
                    <p class="flex items-center gap-2" :title="fullDate(record.updated_at, locale)">
                        <Icon name="clock" :size="13" />
                        {{ t('ui.form.updated', { when: timeAgo(record.updated_at, locale) }) }}
                    </p>
                </div>
            </div>
        </template>

        <form class="space-y-8" @submit.prevent="submit">
            <DynamicForm :schema="schema" :values="form.data()" :errors="form.errors" :disabled="!canEdit" :is-new="!record" @update="update" />

            <!-- Activity -->
            <section v-if="record">
                <h2 class="mb-4 text-base font-semibold">{{ t('ui.history.title') }}</h2>

                <ol v-if="history.length" class="relative space-y-5 ps-10 before:absolute before:inset-y-1 before:start-[13px] before:w-px before:bg-neutral-200">
                    <li v-for="entry in history" :key="entry.id" class="relative">
                        <span class="absolute -start-10 top-0 grid size-7 place-items-center rounded-full border-2 border-white bg-neutral-200 text-[10px] font-semibold">
                            {{ initials(entry.causer) }}
                        </span>
                        <p class="pt-1">
                            <span class="font-medium">{{ entry.causer ?? t('ui.history.system') }}</span>
                            {{ eventLabel(entry) }}
                            <span class="text-xs text-neutral-400" :title="fullDate(entry.created_at, locale)">· {{ timeAgo(entry.created_at, locale) }}</span>
                        </p>
                        <ul v-if="entry.event === 'updated'" class="mt-1.5 space-y-1 text-neutral-600">
                            <li v-for="field in changedFields(entry)" :key="field.name" class="flex flex-wrap items-center gap-1.5">
                                <span class="text-neutral-500">{{ field.label }}:</span>
                                <span class="text-neutral-400 line-through"><FieldValue :field="field" :value="entry.old[field.name]" /></span>
                                <Icon name="arrow-forward" :size="12" class="text-neutral-400 rtl:-scale-x-100" />
                                <FieldValue :field="field" :value="entry.new[field.name]" badge />
                            </li>
                        </ul>
                    </li>
                </ol>
                <p v-else class="text-neutral-400">{{ t('ui.history.empty') }}</p>
            </section>
        </form>
    </AppShell>
</template>
