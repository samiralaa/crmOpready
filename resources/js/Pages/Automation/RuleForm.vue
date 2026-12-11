<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

import Icon from '@/Components/Icon.vue';
import AppShell from '@/Layouts/AppShell.vue';
import { useT } from '@/lib/i18n';
import type { AutomationDocType, Option, RuleAction, RuleCondition, RuleActionValue, RuleFormData, TriggerType, WhatsAppTemplate } from '@/types';

const props = defineProps<{
    rule: {
        id: number;
        name: string;
        is_active: boolean;
        doctype: string | null;
        trigger: TriggerType;
        trigger_value: string | null;
        conditions: RuleCondition[] | null;
        actions: RuleAction[];
        run_count: number;
    } | null;
    catalog: {
        doctypes: AutomationDocType[];
        operators: string[];
        actions: string[];
        users: { id: number; name: string }[];
        roles: Option[];
        activity_types: Option[];
        templates: WhatsAppTemplate[];
        whatsapp: boolean;
        ai: boolean;
    };
}>();

const t = useT();

const form = useForm<RuleFormData>({
    name: props.rule?.name ?? '',
    is_active: props.rule?.is_active ?? true,
    trigger: props.rule?.trigger ?? 'created',
    doctype: props.rule?.doctype ?? 'Lead',
    trigger_value: props.rule?.trigger_value ?? '',
    conditions: (props.rule?.conditions ?? []).map((c) => ({ ...c, value: c.value ?? '' })),
    actions: (props.rule?.actions ?? []).map((a) => ({ ...a })),
});

const title = computed(() => props.rule?.name ?? t('ui.automation.add'));
const triggers: TriggerType[] = ['created', 'updated', 'status_changed', 'whatsapp_received'];
const isChat = computed(() => form.trigger === 'whatsapp_received');

// Chat rules act on the chat's lead when there is one.
const doctype = computed<AutomationDocType | undefined>(() =>
    props.catalog.doctypes.find((d) => d.name === (isChat.value ? 'Lead' : form.doctype)),
);
const doctypes = computed(() => props.catalog.doctypes.filter((d) => form.trigger !== 'status_changed' || d.status_field));

watch(
    () => [form.trigger, form.doctype],
    () => {
        if (form.trigger === 'status_changed' && !doctype.value?.status_field) {
            form.doctype = doctypes.value[0]?.name ?? 'Lead';
        }
    },
);

// What conditions can check and placeholders can insert
interface ContextField {
    name: string;
    label: string;
    options: Option[] | null;
}

const contextFields = computed<ContextField[]>(() => {
    const fields: ContextField[] = (doctype.value?.fields ?? []).map((f) => ({ name: f.name, label: f.label, options: f.options }));

    fields.unshift({ name: 'number', label: t('ui.automation.number'), options: null });
    fields.push({ name: 'owner_name', label: t('ui.automation.owner_name'), options: null });

    if (isChat.value) {
        fields.unshift(
            { name: 'message', label: t('ui.automation.message_text'), options: null },
            { name: 'contact_name', label: t('ui.automation.contact_name'), options: null },
            { name: 'phone', label: t('ui.inbox.phone'), options: null },
        );
    }

    return fields;
});

const fieldMap = computed(() => new Map(contextFields.value.map((f) => [f.name, f])));
// Ids of linked records are not useful in texts.
const placeholders = computed(() => {
    const links = new Set((doctype.value?.fields ?? []).filter((f) => f.type === 'Link').map((f) => f.name));

    return [...contextFields.value.map((f) => f.name).filter((name) => !links.has(name)), 'company'];
});
const editableFields = computed(() => (isChat.value ? [] : (doctype.value?.fields ?? []).filter((f) => f.editable)));

const noValue = ['is_empty', 'is_not_empty'];

function addCondition(): void {
    form.conditions.push({ field: contextFields.value[0]?.name ?? 'number', operator: 'equals', value: '' });
}

// Actions
function blankAction(type: string): RuleAction {
    switch (type) {
        case 'assign_owner':
            return { type, mode: 'round_robin', role: 'Sales User', user_id: null };
        case 'set_field':
            return { type, field: editableFields.value[0]?.name ?? '', value: '' };
        case 'create_activity':
            return { type, subject: '', activity_type: 'call', due_in_hours: 24, assign_to: 'owner', user_id: null };
        case 'notify':
            return { type, to: 'owner', user_id: null, role: 'Sales Manager', title: '', body: '' };
        case 'send_whatsapp_template':
            return { type, template_id: props.catalog.templates[0]?.id ?? null, params: [] };
        case 'analyze_conversation':
            return { type };
        default:
            return { type, text: '' };
    }
}

const availableActions = computed(() =>
    props.catalog.actions.filter((type) => {
        if ((type.startsWith('send_whatsapp') || type === 'analyze_conversation') && !props.catalog.whatsapp) {
            return false;
        }

        if (type === 'analyze_conversation' && !props.catalog.ai) {
            return false;
        }

        return !(type === 'set_field' && isChat.value);
    }),
);

function addAction(type: string): void {
    form.actions.push(blankAction(type));
}

function changeType(index: number, type: string): void {
    form.actions[index] = blankAction(type);
}

function templateFor(action: RuleAction): WhatsAppTemplate | undefined {
    return props.catalog.templates.find((tpl) => tpl.id === Number(action.template_id));
}

function params(action: RuleAction): string[] {
    const count = templateFor(action)?.variables ?? 0;
    const current = Array.isArray(action.params) ? (action.params as string[]) : [];

    if (current.length !== count) {
        action.params = Array.from({ length: count }, (_, i) => current[i] ?? '');
    }

    return action.params as string[];
}

function fieldOptions(name: RuleActionValue | undefined): Option[] | null {
    return doctype.value?.fields.find((f) => f.name === name)?.options ?? null;
}

function error(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        doctype: isChat.value ? null : data.doctype,
        trigger_value: data.trigger_value || null,
    }));

    if (props.rule) {
        form.put(`/app/settings/automation/${props.rule.id}`, { preserveScroll: true });
    } else {
        form.post('/app/settings/automation');
    }
}

function destroy(): void {
    if (props.rule && window.confirm(t('ui.automation.delete_confirm'))) {
        router.delete(`/app/settings/automation/${props.rule.id}`);
    }
}
</script>

<template>
    <AppShell :title="title">
        <template #title>
            <div class="min-w-0">
                <Link href="/app/settings/automation" class="text-xs text-neutral-500 hover:underline">{{ t('ui.automation.title') }}</Link>
                <h1 class="truncate text-xl font-semibold">{{ title }}</h1>
            </div>
        </template>

        <template #actions>
            <button v-if="rule" type="button" class="btn-ghost text-red-600" @click="destroy">
                <Icon name="trash" :size="14" />
            </button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="submit">{{ t('ui.form.save') }}</button>
        </template>

        <form class="max-w-4xl space-y-4" @submit.prevent="submit">
            <!-- Name -->
            <section class="card grid gap-x-8 gap-y-4 p-5 md:grid-cols-[1fr_auto]">
                <div>
                    <label class="label">{{ t('ui.automation.name') }} <span class="text-red-500">*</span></label>
                    <input v-model="form.name" class="input" required :placeholder="t('ui.automation.name_placeholder')" />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p>
                </div>
                <label class="flex items-center gap-2 self-end pb-2">
                    <input v-model="form.is_active" type="checkbox" class="size-4 accent-neutral-900" />
                    {{ t('ui.automation.active') }}
                </label>
            </section>

            <!-- When -->
            <section class="card p-5">
                <h2 class="mb-4 flex items-center gap-2 font-semibold">
                    <span class="grid size-6 place-items-center rounded-full bg-neutral-900 text-xs text-white">1</span>
                    {{ t('ui.automation.when') }}
                </h2>
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label class="label">{{ t('ui.automation.trigger') }}</label>
                        <select v-model="form.trigger" class="input" @change="form.trigger_value = ''">
                            <option v-for="trigger in triggers" :key="trigger" :value="trigger" :disabled="trigger === 'whatsapp_received' && !catalog.whatsapp">
                                {{ t(`ui.automation.trigger_${trigger}`) }}
                            </option>
                        </select>
                        <p v-if="form.errors.trigger" class="mt-1 text-xs text-red-600">{{ form.errors.trigger }}</p>
                    </div>
                    <div v-if="!isChat">
                        <label class="label">{{ t('ui.automation.doctype') }}</label>
                        <select v-model="form.doctype" class="input" @change="form.trigger_value = ''">
                            <option v-for="d in doctypes" :key="d.name" :value="d.name">{{ d.label }}</option>
                        </select>
                    </div>
                    <div v-if="form.trigger === 'updated'">
                        <label class="label">{{ t('ui.automation.changed_field') }}</label>
                        <select v-model="form.trigger_value" class="input">
                            <option value="">{{ t('ui.automation.any_field') }}</option>
                            <option v-for="field in doctype?.fields ?? []" :key="field.name" :value="field.name">{{ field.label }}</option>
                        </select>
                    </div>
                    <div v-else-if="form.trigger === 'status_changed'">
                        <label class="label">{{ t('ui.automation.to_status') }}</label>
                        <select v-model="form.trigger_value" class="input">
                            <option value="">{{ t('ui.automation.any_status') }}</option>
                            <option v-for="status in doctype?.statuses ?? []" :key="status.value" :value="status.value">{{ status.label }}</option>
                        </select>
                    </div>
                    <label v-else-if="isChat" class="flex items-center gap-2 self-end pb-2 md:col-span-2">
                        <input
                            type="checkbox"
                            class="size-4 accent-neutral-900"
                            :checked="form.trigger_value === 'new'"
                            @change="form.trigger_value = ($event.target as HTMLInputElement).checked ? 'new' : ''"
                        />
                        {{ t('ui.automation.first_message_only') }}
                    </label>
                </div>
            </section>

            <!-- If -->
            <section class="card p-5">
                <h2 class="mb-1 flex items-center gap-2 font-semibold">
                    <span class="grid size-6 place-items-center rounded-full bg-neutral-900 text-xs text-white">2</span>
                    {{ t('ui.automation.if') }}
                </h2>
                <p class="mb-4 ps-8 text-xs text-neutral-500">{{ t('ui.automation.if_hint') }}</p>

                <div v-for="(condition, index) in form.conditions" :key="index" class="mb-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <select v-model="condition.field" class="input w-48">
                            <option v-for="field in contextFields" :key="field.name" :value="field.name">{{ field.label }}</option>
                        </select>
                        <select v-model="condition.operator" class="input w-40">
                            <option v-for="operator in catalog.operators" :key="operator" :value="operator">{{ t(`ui.automation.op_${operator}`) }}</option>
                        </select>
                        <template v-if="!noValue.includes(condition.operator)">
                            <select v-if="fieldMap.get(condition.field)?.options && condition.operator !== 'in'" v-model="condition.value" class="input w-48">
                                <option v-for="option in fieldMap.get(condition.field)?.options ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                            <input v-else v-model="condition.value" class="input w-48" :placeholder="condition.operator === 'in' ? 'a, b, c' : ''" />
                        </template>
                        <button type="button" class="btn-ghost size-8 px-0 text-neutral-400 hover:text-red-600" @click="form.conditions.splice(index, 1)">
                            <Icon name="x" :size="14" />
                        </button>
                    </div>
                    <p v-if="error(`conditions.${index}`)" class="mt-1 text-xs text-red-600">{{ error(`conditions.${index}`) }}</p>
                </div>

                <button type="button" class="btn-ghost h-8" @click="addCondition">
                    <Icon name="plus" :size="14" />
                    {{ t('ui.automation.add_condition') }}
                </button>
            </section>

            <!-- Then -->
            <section class="card p-5">
                <h2 class="mb-1 flex items-center gap-2 font-semibold">
                    <span class="grid size-6 place-items-center rounded-full bg-neutral-900 text-xs text-white">3</span>
                    {{ t('ui.automation.then') }}
                </h2>
                <p class="mb-4 ps-8 text-xs text-neutral-500">
                    {{ t('ui.automation.placeholders') }}
                    <code v-for="name in placeholders" :key="name" class="mx-0.5 inline-block rounded bg-neutral-100 px-1 text-[11px]" dir="ltr" v-text="`{{${name}}}`" />
                </p>
                <p v-if="form.errors.actions" class="mb-2 text-xs text-red-600">{{ form.errors.actions }}</p>

                <div v-for="(action, index) in form.actions" :key="index" class="mb-3 rounded-lg border border-neutral-200 p-4">
                    <div class="mb-3 flex items-center gap-2">
                        <span class="text-xs text-neutral-400">{{ index + 1 }}.</span>
                        <select :value="action.type" class="input w-64" @change="changeType(index, ($event.target as HTMLSelectElement).value)">
                            <option v-for="type in availableActions" :key="type" :value="type">{{ t(`ui.automation.action_${type}`) }}</option>
                        </select>
                        <button type="button" class="btn-ghost ms-auto size-8 px-0 text-neutral-400 hover:text-red-600" @click="form.actions.splice(index, 1)">
                            <Icon name="trash" :size="14" />
                        </button>
                    </div>

                    <!-- Assign -->
                    <div v-if="action.type === 'assign_owner'" class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="label">{{ t('ui.automation.assign_mode') }}</label>
                            <select v-model="action.mode" class="input">
                                <option value="round_robin">{{ t('ui.automation.round_robin') }}</option>
                                <option value="user">{{ t('ui.automation.specific_user') }}</option>
                            </select>
                        </div>
                        <div v-if="action.mode === 'user'">
                            <label class="label">{{ t('ui.automation.user') }}</label>
                            <select v-model="action.user_id" class="input">
                                <option v-for="user in catalog.users" :key="user.id" :value="user.id">{{ user.name }}</option>
                            </select>
                        </div>
                        <div v-else>
                            <label class="label">{{ t('ui.automation.among_role') }}</label>
                            <select v-model="action.role" class="input">
                                <option v-for="role in catalog.roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Set field -->
                    <div v-else-if="action.type === 'set_field'" class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="label">{{ t('ui.automation.field') }}</label>
                            <select v-model="action.field" class="input" @change="action.value = ''">
                                <option v-for="field in editableFields" :key="field.name" :value="field.name">{{ field.label }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="label">{{ t('ui.automation.value') }}</label>
                            <select v-if="fieldOptions(action.field)" v-model="action.value" class="input">
                                <option v-for="option in fieldOptions(action.field) ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                            <input v-else v-model="action.value" class="input" />
                        </div>
                    </div>

                    <!-- Activity -->
                    <div v-else-if="action.type === 'create_activity'" class="grid gap-4 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <label class="label">{{ t('ui.automation.subject') }}</label>
                            <input v-model="action.subject" class="input" :placeholder="t('ui.automation.subject_placeholder')" />
                        </div>
                        <div>
                            <label class="label">{{ t('ui.automation.activity_type') }}</label>
                            <select v-model="action.activity_type" class="input">
                                <option v-for="option in catalog.activity_types" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="label">{{ t('ui.automation.due_in_hours') }}</label>
                            <input v-model.number="action.due_in_hours" type="number" min="0" step="0.5" class="input" />
                        </div>
                        <div>
                            <label class="label">{{ t('ui.automation.assign_to') }}</label>
                            <select v-model="action.assign_to" class="input">
                                <option value="owner">{{ t('ui.automation.to_owner') }}</option>
                                <option value="user">{{ t('ui.automation.specific_user') }}</option>
                            </select>
                        </div>
                        <div v-if="action.assign_to === 'user'">
                            <label class="label">{{ t('ui.automation.user') }}</label>
                            <select v-model="action.user_id" class="input">
                                <option v-for="user in catalog.users" :key="user.id" :value="user.id">{{ user.name }}</option>
                            </select>
                        </div>
                    </div>

                    <!-- Notify -->
                    <div v-else-if="action.type === 'notify'" class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="label">{{ t('ui.automation.notify_to') }}</label>
                            <select v-model="action.to" class="input">
                                <option value="owner">{{ t('ui.automation.to_owner') }}</option>
                                <option value="role">{{ t('ui.automation.to_role') }}</option>
                                <option value="user">{{ t('ui.automation.specific_user') }}</option>
                            </select>
                        </div>
                        <div v-if="action.to === 'user'">
                            <label class="label">{{ t('ui.automation.user') }}</label>
                            <select v-model="action.user_id" class="input">
                                <option v-for="user in catalog.users" :key="user.id" :value="user.id">{{ user.name }}</option>
                            </select>
                        </div>
                        <div v-else-if="action.to === 'role'">
                            <label class="label">{{ t('ui.automation.role') }}</label>
                            <select v-model="action.role" class="input">
                                <option v-for="role in catalog.roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="label">{{ t('ui.automation.notification_title') }}</label>
                            <input v-model="action.title" class="input" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="label">{{ t('ui.automation.notification_body') }}</label>
                            <input v-model="action.body" class="input" />
                        </div>
                    </div>

                    <!-- WhatsApp template -->
                    <div v-else-if="action.type === 'send_whatsapp_template'" class="grid gap-4 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <label class="label">{{ t('ui.inbox.template') }}</label>
                            <select v-model="action.template_id" class="input">
                                <option v-for="template in catalog.templates" :key="template.id" :value="template.id">{{ template.name }} · {{ template.language }}</option>
                            </select>
                            <p v-if="templateFor(action)" class="mt-1 rounded-md bg-green-50 px-2 py-1 text-xs text-neutral-600">{{ templateFor(action)?.body }}</p>
                        </div>
                        <div v-for="(_, p) in params(action)" :key="p">
                            <label class="label">{{ t('ui.inbox.variable', { n: p + 1 }) }}</label>
                            <input
                                :value="params(action)[p]"
                                class="input"
                                :placeholder="p === 0 ? '{{full_name}}' : ''"
                                @input="params(action)[p] = ($event.target as HTMLInputElement).value"
                            />
                        </div>
                    </div>

                    <!-- AI analysis -->
                    <p v-else-if="action.type === 'analyze_conversation'" class="rounded-md bg-violet-50 px-3 py-2 text-xs leading-5 text-violet-900">
                        {{ t('ui.automation.analyze_hint') }}
                    </p>

                    <!-- WhatsApp text -->
                    <div v-else-if="action.type === 'send_whatsapp_text'">
                        <label class="label">{{ t('ui.automation.text') }}</label>
                        <textarea
                            :value="String(action.text ?? '')"
                            rows="3"
                            class="input h-auto py-2"
                            @input="action.text = ($event.target as HTMLTextAreaElement).value"
                        />
                        <p class="mt-1 text-xs text-neutral-500">{{ t('ui.automation.text_hint') }}</p>
                    </div>

                    <p v-if="error(`actions.${index}`)" class="mt-2 text-xs text-red-600">{{ error(`actions.${index}`) }}</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button v-for="type in availableActions" :key="type" type="button" class="btn-secondary h-8" @click="addAction(type)">
                        <Icon name="plus" :size="13" />
                        {{ t(`ui.automation.action_${type}`) }}
                    </button>
                </div>
            </section>
        </form>
    </AppShell>
</template>
