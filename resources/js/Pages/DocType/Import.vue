<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { postJson } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { download, readSpreadsheet, type Sheet, toCsv } from '@/lib/spreadsheet';
import type { Option, Schema } from '@/types';

interface ImportField {
    name: string;
    label: string;
    labels: string[];
    type: string;
    required: boolean;
    unique: boolean;
    options: Option[] | null;
}

interface RowError {
    row: number;
    messages: string[];
}

const props = defineProps<{
    schema: Schema;
    fields: ImportField[];
}>();

const t = useT();
const BATCH = 100;

type Step = 'pick' | 'map' | 'run' | 'done';

const step = ref<Step>('pick');
const fileName = ref('');
const readError = ref('');
const reading = ref(false);
const dragging = ref(false);
const header = ref<string[]>([]);
const rows = ref<Sheet>([]);
const mapping = ref<string[]>([]); // field name per column, '' = skip
const runAutomation = ref(false);

const processed = ref(0);
const created = ref(0);
const errors = ref<RowError[]>([]);
const fatal = ref('');

const normalize = (text: string): string => text.trim().toLowerCase().replace(/[\s_\-*:]+/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');

function guess(column: string, taken: Set<string>): string {
    const key = normalize(column);
    const field = props.fields.find((f) => !taken.has(f.name) && f.labels.some((label) => normalize(label) === key));

    return field?.name ?? '';
}

async function onFile(file: File | undefined): Promise<void> {
    if (!file) {
        return;
    }

    readError.value = '';
    reading.value = true;

    try {
        const sheet = await readSpreadsheet(file);

        if (sheet.length < 2) {
            readError.value = t('ui.import.empty_file');
            return;
        }

        fileName.value = file.name;
        header.value = sheet[0]!.map((cell, index) => cell || t('ui.import.column', { n: index + 1 }));
        rows.value = sheet.slice(1);

        const taken = new Set<string>();
        mapping.value = header.value.map((column) => {
            const name = guess(column, taken);
            if (name) {
                taken.add(name);
            }
            return name;
        });

        step.value = 'map';
    } catch (error) {
        readError.value = (error as Error).message === 'unsupported' ? t('ui.import.unsupported') : t('ui.import.read_failed');
    } finally {
        reading.value = false;
    }
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    void onFile(event.dataTransfer?.files[0]);
}

function onPick(event: Event): void {
    void onFile((event.target as HTMLInputElement).files?.[0]);
}

const mapped = computed(() => new Set(mapping.value.filter(Boolean)));
const missingRequired = computed(() => props.fields.filter((f) => f.required && !mapped.value.has(f.name)));
const duplicates = computed(() => {
    const seen = new Map<string, number>();
    mapping.value.filter(Boolean).forEach((name) => seen.set(name, (seen.get(name) ?? 0) + 1));

    return [...seen.entries()].filter(([, n]) => n > 1).map(([name]) => name);
});
const canImport = computed(() => mapped.value.size > 0 && missingRequired.value.length === 0 && duplicates.value.length === 0);
const preview = computed(() => rows.value.slice(0, 5));
const fieldLabel = (name: string): string => props.fields.find((f) => f.name === name)?.label ?? name;

function rowObject(row: string[]): Record<string, string> {
    const values: Record<string, string> = {};

    mapping.value.forEach((field, column) => {
        if (field) {
            values[field] = row[column] ?? '';
        }
    });

    return values;
}

async function start(): Promise<void> {
    step.value = 'run';
    processed.value = 0;
    created.value = 0;
    errors.value = [];
    fatal.value = '';

    for (let i = 0; i < rows.value.length; i += BATCH) {
        const batch = rows.value.slice(i, i + BATCH);

        try {
            const result = await postJson<{ created: number; errors: RowError[] }>(`/app/${props.schema.slug}/import`, {
                rows: batch.map(rowObject),
                first_row: i + 2, // spreadsheet row number (row 1 is the header)
                run_automation: runAutomation.value,
            });

            created.value += result.created;
            errors.value.push(...result.errors);
        } catch (error) {
            fatal.value = (error as Error).message;
            break;
        }

        processed.value = Math.min(rows.value.length, i + BATCH);
    }

    step.value = 'done';
}

const progress = computed(() => (rows.value.length ? Math.round((processed.value / rows.value.length) * 100) : 0));

function downloadTemplate(): void {
    const example = props.fields.map((f) => (f.options?.[0]?.label ?? ''));
    download(toCsv([props.fields.map((f) => f.label), example]), `${props.schema.slug}-template.csv`);
}

function downloadErrors(): void {
    const failed = errors.value.map((error) => [...(rows.value[error.row - 2] ?? []), error.messages.join(' | ')]);
    download(toCsv([[...header.value, t('ui.import.reason')], ...failed]), `${props.schema.slug}-errors.csv`);
}

function reset(): void {
    step.value = 'pick';
    rows.value = [];
    header.value = [];
    mapping.value = [];
    fileName.value = '';
}
</script>

<template>
    <AppShell :title="t('ui.import.title', { doctype: schema.label })">
        <template #title>
            <div class="min-w-0">
                <Link :href="`/app/${schema.slug}`" class="text-xs text-neutral-500 hover:underline">{{ schema.label }}</Link>
                <h1 class="truncate text-xl font-semibold">{{ t('ui.import.title', { doctype: schema.label }) }}</h1>
            </div>
        </template>

        <template #actions>
            <button type="button" class="btn-secondary" @click="downloadTemplate">
                <Icon name="file-plus" :size="14" />
                {{ t('ui.import.template') }}
            </button>
            <button v-if="step === 'map'" type="button" class="btn-primary" :disabled="!canImport" @click="start">
                {{ t('ui.import.start', { count: rows.length }) }}
            </button>
        </template>

        <!-- 1. Pick a file -->
        <div v-if="step === 'pick'" class="max-w-3xl space-y-4">
            <label
                class="card flex cursor-pointer flex-col items-center gap-3 border-2 border-dashed px-6 py-14 text-center transition"
                :class="dragging ? 'border-neutral-900 bg-neutral-50' : 'border-neutral-300 hover:border-neutral-400'"
                @dragover.prevent="dragging = true"
                @dragleave="dragging = false"
                @drop.prevent="onDrop"
            >
                <span class="grid size-12 place-items-center rounded-full bg-neutral-100"><Icon name="file-plus" :size="22" /></span>
                <span class="font-medium">{{ reading ? t('ui.import.reading') : t('ui.import.drop') }}</span>
                <span class="text-xs text-neutral-500">{{ t('ui.import.formats') }}</span>
                <input type="file" accept=".xlsx,.csv" class="hidden" @change="onPick" />
            </label>
            <p v-if="readError" class="rounded-md bg-red-50 px-3 py-2 text-red-800">{{ readError }}</p>

            <div class="card p-4 text-neutral-600">
                <p class="mb-2 font-medium text-neutral-900">{{ t('ui.import.tips') }}</p>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5">
                    <li>{{ t('ui.import.tip_header') }}</li>
                    <li>{{ t('ui.import.tip_links') }}</li>
                    <li>{{ t('ui.import.tip_choices') }}</li>
                    <li>{{ t('ui.import.tip_dates') }}</li>
                </ul>
            </div>
        </div>

        <!-- 2. Match columns -->
        <div v-else-if="step === 'map'" class="space-y-4">
            <div class="card flex flex-wrap items-center gap-3 px-4 py-3">
                <Icon name="file-plus" :size="16" class="text-neutral-500" />
                <span class="font-medium" dir="auto">{{ fileName }}</span>
                <span class="text-neutral-500">{{ t('ui.import.rows', { count: rows.length }) }}</span>
                <button type="button" class="ms-auto text-xs text-neutral-500 hover:underline" @click="reset">{{ t('ui.import.other_file') }}</button>
            </div>

            <div v-if="missingRequired.length" class="rounded-md bg-amber-50 px-3 py-2 text-amber-900">
                {{ t('ui.import.missing', { fields: missingRequired.map((f) => f.label).join('، ') }) }}
            </div>
            <div v-if="duplicates.length" class="rounded-md bg-amber-50 px-3 py-2 text-amber-900">
                {{ t('ui.import.duplicate', { fields: duplicates.map(fieldLabel).join('، ') }) }}
            </div>

            <div class="card overflow-x-auto">
                <table class="w-full min-w-max text-start">
                    <thead>
                        <tr class="border-b border-neutral-200 bg-neutral-50 text-xs text-neutral-500">
                            <th class="px-3 py-2 text-start font-normal">{{ t('ui.import.file_column') }}</th>
                            <th v-for="(column, index) in header" :key="index" class="min-w-44 px-3 py-2 text-start font-medium text-neutral-800" dir="auto">{{ column }}</th>
                        </tr>
                        <tr class="border-b border-neutral-200">
                            <th class="px-3 py-2 text-start text-xs font-normal text-neutral-500">{{ t('ui.import.field') }}</th>
                            <th v-for="(_, index) in header" :key="index" class="px-3 py-2">
                                <select v-model="mapping[index]" class="input h-8" :class="mapping[index] ? '' : 'text-neutral-400'">
                                    <option value="">{{ t('ui.import.skip') }}</option>
                                    <option v-for="field in fields" :key="field.name" :value="field.name">{{ field.label }}{{ field.required ? ' *' : '' }}</option>
                                </select>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, r) in preview" :key="r" class="border-b border-neutral-100 last:border-0">
                            <td class="px-3 py-2 text-xs text-neutral-400 tabular-nums">{{ r + 2 }}</td>
                            <td v-for="(_, c) in header" :key="c" class="max-w-56 truncate px-3 py-2" :class="mapping[c] ? '' : 'text-neutral-400'" dir="auto">
                                {{ row[c] }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <label class="flex items-center gap-2">
                <input v-model="runAutomation" type="checkbox" class="size-4 accent-neutral-900" />
                {{ t('ui.import.run_automation') }}
            </label>
        </div>

        <!-- 3. Import -->
        <div v-else class="card max-w-3xl space-y-4 p-6">
            <template v-if="step === 'run'">
                <p class="font-medium">{{ t('ui.import.importing', { done: processed, total: rows.length }) }}</p>
                <div class="h-2 overflow-hidden rounded-full bg-neutral-100" dir="ltr">
                    <div class="h-full rounded-full bg-neutral-900 transition-all" :style="{ width: `${progress}%` }" />
                </div>
            </template>

            <template v-else>
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-full" :class="errors.length || fatal ? 'bg-amber-50 text-amber-700' : 'bg-green-50 text-green-700'">
                        <Icon :name="errors.length || fatal ? 'alert' : 'check'" :size="20" />
                    </span>
                    <div>
                        <p class="font-semibold">{{ t('ui.import.created', { count: created }) }}</p>
                        <p v-if="errors.length" class="text-neutral-500">{{ t('ui.import.failed', { count: errors.length }) }}</p>
                    </div>
                </div>

                <p v-if="fatal" class="rounded-md bg-red-50 px-3 py-2 text-red-800">{{ t('ui.import.stopped') }} {{ fatal }}</p>

                <div v-if="errors.length" class="overflow-hidden rounded-md border border-neutral-200">
                    <div class="max-h-80 overflow-y-auto">
                        <div v-for="error in errors" :key="error.row" class="flex gap-3 border-b border-neutral-100 px-3 py-2 last:border-0">
                            <span class="w-16 shrink-0 text-xs text-neutral-500">{{ t('ui.import.row', { n: error.row }) }}</span>
                            <span class="text-red-700">{{ error.messages.join(' — ') }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Link :href="`/app/${schema.slug}`" class="btn-primary">{{ t('ui.import.open_list', { doctype: schema.label }) }}</Link>
                    <button v-if="errors.length" type="button" class="btn-secondary" @click="downloadErrors">{{ t('ui.import.download_errors') }}</button>
                    <button type="button" class="btn-ghost" @click="reset">{{ t('ui.import.again') }}</button>
                </div>
            </template>
        </div>
    </AppShell>
</template>
