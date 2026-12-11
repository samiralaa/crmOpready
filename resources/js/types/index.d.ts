export interface MenuItem {
    doctype: string | null;
    label: string;
    href: string;
}

export interface MenuSection {
    key: string;
    label: string;
    icon: string;
    href: string;
    items: MenuItem[];
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    roles: string[];
}

export interface SharedProps {
    [key: string]: unknown;
    app: { name: string; locale: string; dir: 'rtl' | 'ltr' };
    tenant: { id: string; name: string } | null;
    auth: { user: AuthUser | null };
    menu: MenuSection[];
    flash: { success: string | null; error: string | null; invite_link?: string | null };
    translations: Record<string, string>;
    errors: Record<string, string>;
    notifications_unread: number;
    inbox_unread: number | null;
}

export type FieldType =
    | 'Data'
    | 'Text'
    | 'TextEditor'
    | 'Int'
    | 'Float'
    | 'Currency'
    | 'Percent'
    | 'Date'
    | 'Datetime'
    | 'Check'
    | 'Select'
    | 'Link'
    | 'Table'
    | 'Attach'
    | 'Phone'
    | 'Email';

export interface FieldOption {
    value: string | number;
    label: string;
    color?: string;
}

export interface Field {
    name: string;
    type: FieldType;
    label: string;
    required: boolean;
    read_only: boolean;
    hidden: boolean;
    in_list: boolean;
    in_filter: boolean;
    custom: boolean;
    default: unknown;
    target: string | null;
    target_slug: string | null;
    options: FieldOption[];
    child?: Field[];
}

export interface Section {
    label: string | null;
    columns: string[][];
}

export type Ability = 'read' | 'create' | 'write' | 'delete' | 'export';

export interface Schema {
    name: string;
    slug: string;
    label: string;
    title_field: string;
    status_field: string | null;
    fields: Field[];
    layout: Section[];
    list_fields: string[];
    filter_fields: string[];
    abilities: Record<Ability, boolean>;
    print_url: string | null;
    actions: RecordAction[];
}

/** Extra form buttons other modules add (e.g. WhatsApp on a lead). */
export interface RecordAction {
    key: string;
    label: string;
    icon: string;
    href: string;
    when_any: string[];
}

export type Values = Record<string, unknown>;

/** What a form field holds while editing (Inertia's useForm needs concrete types). */
export type RowValue = string | number | boolean | null;

export type FormFieldValue = RowValue | Record<string, RowValue>[];

export type FormValues = Record<string, FormFieldValue>;

export interface RecordData {
    id: number;
    number: string;
    title: string | null;
    values: Values;
    can: { write: boolean; delete: boolean };
    created_at: string | null;
    updated_at: string | null;
}

export interface Paginated<T> {
    data: T[];
    meta: { current_page: number; per_page: number; total: number; last_page: number };
}

export interface HistoryEntry {
    id: number;
    event: 'created' | 'updated' | 'deleted' | string | null;
    causer: string | null;
    old: Values;
    new: Values;
    created_at: string | null;
}

export interface ListQuery {
    q: string;
    filters: Record<string, string>;
    sort: string;
    per_page: number;
}

export interface ListChange {
    q?: string;
    filters?: Record<string, string>;
    sort?: string;
    per_page?: number;
    page?: number;
}

export interface SidebarGroup {
    field: string;
    counts: { value: string | number; count: number }[];
}

export interface IndicatorData {
    label: string;
    color?: string | null;
}

export interface KanbanColumn {
    value: string;
    label: string;
    color?: string;
    count: number;
    sum: number | null;
    records: RecordData[];
}

/* WhatsApp inbox */

export interface ChannelSummary {
    id: number;
    name: string;
    driver: 'fake' | 'meta';
    display_phone: string | null;
}

export interface ConversationItem {
    id: number;
    name: string;
    phone: string;
    preview: string | null;
    last_message_at: string | null;
    unread: number;
    status: 'open' | 'closed';
    assignee: { id: number; name: string } | null;
}

export interface ChatMessage {
    id: number;
    direction: 'in' | 'out';
    type: string;
    body: string | null;
    media_url: string | null;
    media_mime: string | null;
    media_name: string | null;
    template: string | null;
    status: 'queued' | 'sent' | 'delivered' | 'read' | 'failed' | 'received';
    error: string | null;
    sender: string | null;
    at: string;
}

export interface ActiveConversation {
    id: number;
    name: string;
    phone: string;
    status: 'open' | 'closed';
    assigned_to: number | null;
    window_open: boolean;
    window_ends_at: string | null;
    links: { doctype: string; label: string; title: string; href: string }[];
    can_create_lead: boolean;
    insight: ConversationInsight | null;
    last_message_id: number | null;
    messages: ChatMessage[];
}

export interface ConversationInsight {
    id: number;
    summary: string;
    key_points: string[];
    intent: string | null;
    sentiment: 'positive' | 'neutral' | 'negative' | null;
    score: number;
    temperature: 'hot' | 'warm' | 'cold';
    reasons: string[];
    next_step: string | null;
    replies: string[];
    language: string | null;
    model: string;
    at: string;
    last_message_id: number | null;
}

export interface WhatsAppTemplate {
    id: number;
    name: string;
    language: string;
    body: string | null;
    variables: number;
    category?: string | null;
    status?: string;
}

export interface Option {
    value: string;
    label: string;
    color?: string | null;
}

/* Automation */

export type TriggerType = 'created' | 'updated' | 'status_changed' | 'whatsapp_received';

export interface RuleCondition {
    field: string;
    operator: string;
    value: string | null;
}

export type RuleActionValue = string | number | boolean | null | string[];

export interface RuleAction {
    type: string;
    [key: string]: RuleActionValue;
}

export interface RuleFormData {
    name: string;
    is_active: boolean;
    trigger: TriggerType;
    doctype: string;
    trigger_value: string;
    conditions: RuleCondition[];
    actions: RuleAction[];
}

export interface AutomationDocType {
    name: string;
    label: string;
    status_field: string | null;
    statuses: Option[];
    fields: { name: string; label: string; type: string; editable: boolean; options: Option[] | null }[];
    has_owner: boolean;
}
