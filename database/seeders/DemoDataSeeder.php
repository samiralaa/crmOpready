<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;

/**
 * Sample customers, products, leads, deals, activities and a quote, created
 * through the engine (numbers, logs and rules included). Runs inside a tenant:
 *
 *   php artisan tenants:seed --class="Database\Seeders\DemoDataSeeder" --tenants=demo
 */
class DemoDataSeeder extends Seeder
{
    public function run(DocTypeRegistry $registry, RecordRepository $records): void
    {
        if (DB::table('organizations')->exists()) {
            return; // already has data
        }

        $admin = User::role(Roles::SYSTEM_MANAGER)->first();
        $sales = User::role(Roles::SALES_USER)->first() ?? $admin;

        if ($admin === null) {
            return;
        }

        $create = fn (string $doctype, array $values, ?User $as = null) => $records->create($registry->get($doctype), $as ?? $admin, $values);

        $orgs = [
            $create('Organization', ['name' => 'شركة البناء الحديث', 'industry' => 'contracting', 'city' => 'الرياض', 'phone' => '+966112345678', 'owner_id' => $sales->id]),
            $create('Organization', ['name' => 'مؤسسة النخبة للتوزيع', 'industry' => 'distribution', 'city' => 'جدة', 'phone' => '+966122345678', 'owner_id' => $sales->id]),
            $create('Organization', ['name' => 'مصنع الأمل للبلاستيك', 'industry' => 'manufacturing', 'city' => 'الدمام']),
        ];

        $contacts = [
            $create('Contact', ['full_name' => 'خالد العتيبي', 'job_title' => 'مدير المشتريات', 'organization_id' => $orgs[0]->id, 'mobile' => '+966501112233']),
            $create('Contact', ['full_name' => 'سارة الحربي', 'job_title' => 'المدير المالي', 'organization_id' => $orgs[1]->id, 'mobile' => '+966502223344']),
            $create('Contact', ['full_name' => 'محمد الشهري', 'job_title' => 'مدير المصنع', 'organization_id' => $orgs[2]->id, 'mobile' => '+966503334455']),
        ];

        $products = [
            $create('Product', ['name' => 'اشتراك CRM — مستخدم شهري', 'code' => 'CRM-USER', 'unit' => 'month', 'price' => 120]),
            $create('Product', ['name' => 'تهيئة وتدريب', 'code' => 'SETUP', 'unit' => 'service', 'price' => 5000]),
            $create('Product', ['name' => 'ربط واتساب', 'code' => 'WA-INT', 'unit' => 'service', 'price' => 2500]),
        ];

        foreach ([
            ['full_name' => 'عبدالله القحطاني', 'company_name' => 'شركة الرواد للمقاولات', 'mobile' => '+966504445566', 'source' => 'website', 'status' => 'new'],
            ['full_name' => 'نورة الدوسري', 'company_name' => 'عيادات الشفاء', 'mobile' => '+966505556677', 'source' => 'referral', 'status' => 'contacted'],
            ['full_name' => 'فهد المالكي', 'company_name' => 'متاجر الفهد', 'mobile' => '+966506667788', 'source' => 'whatsapp', 'status' => 'new'],
            ['full_name' => 'ريم الزهراني', 'company_name' => null, 'mobile' => '+966507778899', 'source' => 'social', 'status' => 'unqualified'],
        ] as $lead) {
            $create('Lead', array_filter($lead), $sales);
        }

        $deals = [
            $create('Deal', ['title' => 'نظام CRM لشركة البناء الحديث', 'organization_id' => $orgs[0]->id, 'contact_id' => $contacts[0]->id, 'stage' => 'proposal', 'amount' => 48000, 'expected_close' => now()->addDays(20)->toDateString()], $sales),
            $create('Deal', ['title' => 'توسعة مستخدمين — النخبة', 'organization_id' => $orgs[1]->id, 'contact_id' => $contacts[1]->id, 'stage' => 'negotiation', 'amount' => 26000, 'expected_close' => now()->addDays(10)->toDateString()], $sales),
            $create('Deal', ['title' => 'تهيئة مصنع الأمل', 'organization_id' => $orgs[2]->id, 'contact_id' => $contacts[2]->id, 'stage' => 'qualification', 'amount' => 15000, 'expected_close' => now()->addMonth()->toDateString()]),
            $create('Deal', ['title' => 'ربط واتساب — النخبة', 'organization_id' => $orgs[1]->id, 'stage' => 'won', 'amount' => 2500, 'expected_close' => now()->toDateString()], $sales),
        ];

        $create('Activity', ['subject' => 'مكالمة متابعة العرض', 'type' => 'call', 'due_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(), 'deal_id' => $deals[0]->id, 'organization_id' => $orgs[0]->id], $sales);
        $create('Activity', ['subject' => 'اجتماع تفاوض على السعر', 'type' => 'meeting', 'due_at' => now()->addDays(3)->setTime(13, 0)->toDateTimeString(), 'deal_id' => $deals[1]->id], $sales);

        $create('Quote', [
            'organization_id' => $orgs[0]->id,
            'contact_id' => $contacts[0]->id,
            'deal_id' => $deals[0]->id,
            'valid_until' => now()->addDays(30)->toDateString(),
            'status' => 'sent',
            'items' => [
                ['product_id' => $products[0]->id, 'description' => 'اشتراك 25 مستخدم لمدة 12 شهر', 'qty' => 300, 'rate' => 120],
                ['product_id' => $products[1]->id, 'description' => 'تهيئة النظام وتدريب الفريق', 'qty' => 1, 'rate' => 5000],
                ['product_id' => $products[2]->id, 'description' => 'ربط واتساب للأعمال', 'qty' => 1, 'rate' => 2500],
            ],
            'discount_percent' => 5,
            'terms' => 'الأسعار شاملة الدعم الفني لمدة سنة. الدفع 50% مقدم و50% عند التشغيل.',
        ], $sales);

        $this->call(MessagingDemoSeeder::class);
    }
}
