<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Support\Roles;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\NamingService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Defaults every new company starts with. Runs inside the tenant database
 * right after its tables are created, and is safe to run again.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(DocTypeRegistry $registry, NamingService $naming): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Roles::defaults() as $role) {
            Role::findOrCreate($role, 'web');
        }

        // Default reasons for losing a deal; managers can edit them.
        if (Schema::hasTable('crm_lost_reasons') && DB::table('crm_lost_reasons')->doesntExist()) {
            $definition = $registry->get('LostReason');

            foreach (['السعر أعلى من المنافسين', 'اختار منافس', 'التوقيت مش مناسب', 'مفيش ميزانية', 'مفيش رد من العميل'] as $reason) {
                DB::table('crm_lost_reasons')->insert([
                    'number' => $naming->next($definition),
                    'reason' => $reason,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->automationRules();
    }

    /**
     * Starter automation rules; managers can edit, switch off or delete them.
     */
    private function automationRules(): void
    {
        if (! Schema::hasTable('automation_rules') || DB::table('automation_rules')->exists()) {
            return;
        }

        $rules = [
            [
                'name' => 'مهمة اتصال لكل عميل محتمل جديد',
                'is_active' => true,
                'doctype' => 'Lead',
                'trigger' => 'created',
                'trigger_value' => null,
                'conditions' => [],
                'actions' => [['type' => 'create_activity', 'subject' => 'اتصال بـ {{full_name}}', 'activity_type' => 'call', 'due_in_hours' => 4, 'assign_to' => 'owner']],
            ],
            [
                'name' => 'إشعار المسؤول برسالة واتساب جديدة',
                'is_active' => true,
                'doctype' => null,
                'trigger' => 'whatsapp_received',
                'trigger_value' => null,
                'conditions' => [],
                'actions' => [['type' => 'notify', 'to' => 'owner', 'title' => 'رسالة واتساب من {{contact_name}}', 'body' => '{{message}}']],
            ],
            [
                'name' => 'تنبيه مدير المبيعات عند خسارة صفقة',
                'is_active' => true,
                'doctype' => 'Deal',
                'trigger' => 'status_changed',
                'trigger_value' => 'lost',
                'conditions' => [],
                'actions' => [['type' => 'notify', 'to' => 'role', 'role' => Roles::SALES_MANAGER, 'title' => 'خسارة صفقة {{title}}', 'body' => 'المسؤول: {{owner_name}} — القيمة: {{amount}} {{currency}}']],
            ],
            [
                'name' => 'تنبيه مدير المبيعات بعميل ساخن',
                'is_active' => true,
                'doctype' => 'Lead',
                'trigger' => 'updated',
                'trigger_value' => 'ai_temperature',
                'conditions' => [['field' => 'ai_temperature', 'operator' => 'equals', 'value' => 'hot']],
                'actions' => [['type' => 'notify', 'to' => 'role', 'role' => Roles::SALES_MANAGER, 'title' => 'عميل ساخن: {{full_name}} ({{ai_score}}%)', 'body' => '{{ai_summary}}']],
            ],
            [
                'name' => 'تحليل أول رسالة واتساب بالذكاء الاصطناعي',
                'is_active' => false,
                'doctype' => null,
                'trigger' => 'whatsapp_received',
                'trigger_value' => 'new',
                'conditions' => [],
                'actions' => [
                    ['type' => 'analyze_conversation'],
                    ['type' => 'notify', 'to' => 'owner', 'title' => 'عميل جديد على واتساب: {{contact_name}} — {{ai_score}}%', 'body' => '{{ai_summary}} — الخطوة التالية: {{ai_next_step}}'],
                ],
            ],
            [
                'name' => 'توزيع عملاء الواتساب على المندوبين بالتناوب',
                'is_active' => false,
                'doctype' => 'Lead',
                'trigger' => 'created',
                'trigger_value' => null,
                'conditions' => [['field' => 'source', 'operator' => 'equals', 'value' => 'whatsapp']],
                'actions' => [['type' => 'assign_owner', 'mode' => 'round_robin', 'role' => Roles::SALES_USER]],
            ],
        ];

        foreach ($rules as $rule) {
            DB::table('automation_rules')->insert([
                ...$rule,
                'conditions' => json_encode($rule['conditions'], JSON_UNESCAPED_UNICODE),
                'actions' => json_encode($rule['actions'], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
