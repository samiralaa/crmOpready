<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';

interface StandardField {
    name: string;
    label: Record<string, string>;
    type: string;
    required: boolean;
    hidden: boolean;
    in_list: boolean;
    locked: boolean;
    customized: string[];
}

interface CustomField {
    id: number;
    name: string;
    type: string;
    label: Record<string, string>;
    options: string[];
    required: boolean;
    in_list: boolean;
}

const props = defineProps<{
    doctype: { name: string; slug: string; label: string };
    standard: StandardField[];
    custom: CustomField[];
    types: string[];
}>();

const t = useT();

// Add / edit a custom field
const editing = ref<CustomField | null>(null);
const panelOpen = ref(false);

const form = useForm({
    label_ar: '',
    label_en: '',
    type: 'Data',
    options_text: '',
    required: false,
    in_list: false,
});

function openNew(): void {
    editing.value = null;
    form.reset();
    form.clearErrors();
    panelOpen.value = true;
}

function openEdit(field: CustomField): void {
    editing.value = field;
    form.clearErrors();
    form.label_ar = field.label.ar ?? '';
    form.label_en = field.label.en ?? '';
    form.type = field.type;
    form.options_text = field.options.join('\n');
    form.required = field.required;
    form.in_list = field.in_list;
    panelOpen.value = true;
}

function saveField(): void {
    const base = `/app/settings/customize/${props.doctype.slug}/fields`;

    form.transform((data) => ({
        label_ar: data.label_ar,
        label_en: data.label_en || null,
        type: data.type,
        options: data.options_text.split('\n'),
        required: data.required,
        in_list: data.in_list,
    }));

    const options = { preserveScroll: true, onSuccess: () => (panelOpen.value = false) };

    if (editing.value) {
        form.put(`${base}/${editing.value.id}`, options);
    } else {
        form.post(base, options);
    }
}

function removeField(field: CustomField): void {
    if (window.confirm(t('ui.customize.delete_confirm', { label: field.label.ar ?? field.name }))) {
        router.delete(`/app/settings/customize/${props.doctype.slug}/fields/${field.id}`, { preserveScroll: true });
    }
}

function move(field: CustomField, direction: 'up' | 'down'): void {
    router.post(`/app/settings/customize/${props.doctype.slug}/fields/${field.id}/move`, { direction }, { preserveScroll: true });
}

// Our fields: rename / hide / show in list
const standardEdit = ref<string | null>(null);
const standardForm = useForm({ label_ar: '', label_en: '', hidden: false, in_list: false, restore: false });

function editStandard(field: StandardField): void {
    standardEdit.value = field.name;
    standardForm.label_ar = field.label.ar ?? '';
    standardForm.label_en = field.label.en ?? '';
    standardForm.hidden = field.hidden;
    standardForm.in_list = field.in_list;
    standardForm.restore = false;
}

function saveStandard(reset = false): void {
    if (!standardEdit.value) {
        return;
    }

    standardForm.restore = reset;
    standardForm.transform(({ restore, ...data }) => ({ ...data, reset: restore }));
    standardForm.put(`/app/settings/customize/${props.doctype.slug}/standard/${standardEdit.value}`, {
        preserveScroll: true,
        onSuccess: () => (standardEdit.value = null),
    });
}

const optionsError = computed(() => (form.errors as Record<string, string | undefined>).options);
const typeLabel = (type: string): string => t(`ui.customize.type_${type}`);
</script>

<template>
    <AppShell :title="doctype.label">
        <template #title>
            <div class="min-w-0">
                <Link href="/app/settings/customize" class="text-xs text-neutral-500 hover:underline">{{ t('ui.customize.title') }}</Link>
                <h1 class="truncate text-xl font-semibold">{{ t('ui.customize.doctype_title', { doctype: doctype.label }) }}</h1>
            </div>
        </template>

        <template #actions>
            <Link :href="`/app/${doctype.slug}/new`" class="btn-secondary">
                <Icon name="external" :size="14" />
                {{ t('ui.customize.preview') }}
            </Link>
            <button type="button" class="btn-primary" @click="openNew">
                <Icon name="plus" :size="14" />
                {{ t('ui.customize.add_field') }}
            </button>
        </template>

        <div class="max-w-4xl space-y-6">
            <!-- Custom fields -->
            <section class="card overflow-hidden">
                <div class="border-b border-neutral-200 px-4 py-3">
                    <h2 class="font-semibold">{{ t('ui.customize.custom_fields') }}</h2>
                    <p class="text-xs text-neutral-500">{{ t('ui.customize.custom_hint') }}</p>
                </div>
                <div v-for="(field, index) in custom" :key="field.id" class="flex items-center gap-3 border-b border-neutral-100 px-4 py-2.5 last:border-0">
                    <div class="flex flex-col">
                        <button type="button" class="text-neutral-400 hover:text-neutral-900 disabled:opacity-30" :disabled="index === 0" @click="move(field, 'up')">
                            <Icon name="chevron-down" :size="14" class="rotate-180" />
                        </button>
                        <button type="button" class="text-neutral-400 hover:text-neutral-900 disabled:opacity-30" :disabled="index === custom.length - 1" @click="move(field, 'down')">
                            <Icon name="chevron-down" :size="14" />
                        </button>
                    </div>
                    <button type="button" class="min-w-0 flex-1 text-start" @click="openEdit(field)">
                        <span class="block font-medium">
                            {{ field.label.ar ?? field.name }}
                            <span v-if="field.required" class="text-red-500">*</span>
                        </span>
                        <span class="block text-xs text-neutral-500">
                            {{ typeLabel(field.type) }}
                            <span v-if="field.options.length"> · {{ field.options.join('، ') }}</span>
                            <span v-if="field.in_list"> · {{ t('ui.customize.in_list') }}</span>
                        </span>
                    </button>
                    <code class="hidden text-[11px] text-neutral-400 sm:block" dir="ltr">{{ field.name }}</code>
                    <button type="button" class="btn-ghost size-8 px-0 text-neutral-400 hover:text-red-600" :title="t('ui.common.delete')" @click="removeField(field)">
                        <Icon name="trash" :size="14" />
                    </button>
                </div>
                <div v-if="custom.length === 0" class="px-4 py-8 text-center text-neutral-400">{{ t('ui.customize.no_custom') }}</div>
            </section>

            <!-- Our fields -->
            <section class="card overflow-hidden">
                <div class="border-b border-neutral-200 px-4 py-3">
                    <h2 class="font-semibold">{{ t('ui.customize.standard_fields') }}</h2>
                    <p class="text-xs text-neutral-500">{{ t('ui.customize.standard_hint') }}</p>
                </div>
                <template v-for="field in standard" :key="field.name">
                    <div v-if="standardEdit !== field.name" class="flex items-center gap-3 border-b border-neutral-100 px-4 py-2.5 last:border-0">
                        <div class="min-w-0 flex-1">
                            <span class="block" :class="field.hidden ? 'text-neutral-400 line-through' : 'font-medium'">
                                {{ field.label.ar ?? field.name }}
                                <span v-if="field.required" class="text-red-500">*</span>
                            </span>
                            <span class="block text-xs text-neutral-500">
                                {{ typeLabel(field.type) }}
                                <span v-if="field.in_list"> · {{ t('ui.customize.in_list') }}</span>
                                <span v-if="field.customized.length" class="text-violet-700"> · {{ t('ui.customize.changed') }}</span>
                            </span>
                        </div>
                        <span v-if="field.hidden" class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs text-neutral-500">{{ t('ui.customize.hidden') }}</span>
                        <button type="button" class="btn-ghost h-8 text-xs" @click="editStandard(field)">{{ t('ui.customize.edit') }}</button>
                    </div>

                    <form v-else class="grid gap-3 border-b border-neutral-100 bg-neutral-50 px-4 py-3 md:grid-cols-2" @submit.prevent="saveStandard()">
                        <div>
                            <label class="label">{{ t('ui.customize.label_ar') }}</label>
                            <input v-model="standardForm.label_ar" class="input bg-white" required />
                        </div>
                        <div>
                            <label class="label">{{ t('ui.customize.label_en') }}</label>
                            <input v-model="standardForm.label_en" class="input bg-white" dir="ltr" />
                        </div>
                        <label class="flex items-center gap-2" :class="field.locked ? 'text-neutral-400' : ''">
                            <input v-model="standardForm.hidden" type="checkbox" class="size-4 accent-neutral-900" :disabled="field.locked" />
                            {{ t('ui.customize.hide') }}
                            <span v-if="field.locked" class="text-xs">({{ t('ui.customize.cannot_hide') }})</span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input v-model="standardForm.in_list" type="checkbox" class="size-4 accent-neutral-900" />
                            {{ t('ui.customize.show_in_list') }}
                        </label>
                        <div class="flex flex-wrap gap-2 md:col-span-2">
                            <button type="submit" class="btn-primary h-8" :disabled="standardForm.processing">{{ t('ui.form.save') }}</button>
                            <button type="button" class="btn-ghost h-8" @click="standardEdit = null">{{ t('ui.common.cancel') }}</button>
                            <button v-if="field.customized.length" type="button" class="btn-ghost ms-auto h-8 text-xs" @click="saveStandard(true)">{{ t('ui.customize.reset') }}</button>
                        </div>
                    </form>
                </template>
            </section>
        </div>

        <!-- Field panel -->
        <div v-if="panelOpen" class="fixed inset-0 z-50 flex justify-end bg-neutral-900/20" @click.self="panelOpen = false">
            <form class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl" @submit.prevent="saveField">
                <div class="flex items-center justify-between border-b border-neutral-200 px-5 py-4">
                    <h2 class="font-semibold">{{ editing ? t('ui.customize.edit_field') : t('ui.customize.add_field') }}</h2>
                    <button type="button" class="btn-ghost size-8 px-0" @click="panelOpen = false"><Icon name="x" /></button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-5">
                    <div>
                        <label class="label">{{ t('ui.customize.label_ar') }} <span class="text-red-500">*</span></label>
                        <input v-model="form.label_ar" class="input" required :placeholder="t('ui.customize.label_placeholder')" />
                        <p v-if="form.errors.label_ar" class="mt-1 text-xs text-red-600">{{ form.errors.label_ar }}</p>
                    </div>
                    <div>
                        <label class="label">{{ t('ui.customize.label_en') }}</label>
                        <input v-model="form.label_en" class="input" dir="ltr" placeholder="Branch" />
                        <p class="mt-1 text-xs text-neutral-500">{{ t('ui.customize.label_en_hint') }}</p>
                    </div>
                    <div>
                        <label class="label">{{ t('ui.customize.type') }}</label>
                        <select v-model="form.type" class="input" :disabled="!!editing">
                            <option v-for="type in types" :key="type" :value="type">{{ typeLabel(type) }}</option>
                        </select>
                        <p v-if="editing" class="mt-1 text-xs text-neutral-500">{{ t('ui.customize.type_locked') }}</p>
                    </div>
                    <div v-if="form.type === 'Select'">
                        <label class="label">{{ t('ui.customize.options') }}</label>
                        <textarea v-model="form.options_text" rows="5" class="input h-auto py-2" :placeholder="t('ui.customize.options_placeholder')" />
                        <p v-if="optionsError" class="mt-1 text-xs text-red-600">{{ optionsError }}</p>
                    </div>
                    <label class="flex items-center gap-2">
                        <input v-model="form.required" type="checkbox" class="size-4 accent-neutral-900" />
                        {{ t('ui.customize.required') }}
                    </label>
                    <label class="flex items-center gap-2">
                        <input v-model="form.in_list" type="checkbox" class="size-4 accent-neutral-900" />
                        {{ t('ui.customize.show_in_list') }}
                    </label>
                </div>

                <div class="flex justify-end gap-2 border-t border-neutral-200 px-5 py-3">
                    <button type="button" class="btn-secondary" @click="panelOpen = false">{{ t('ui.common.cancel') }}</button>
                    <button type="submit" class="btn-primary" :disabled="form.processing">{{ t('ui.form.save') }}</button>
                </div>
            </form>
        </div>
    </AppShell>
</template>
