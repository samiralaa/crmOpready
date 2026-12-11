<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\WhatsAppTemplate;
use Modules\Messaging\Services\InboundProcessor;
use Modules\Messaging\Services\MessageSender;
use Modules\Messaging\Services\WhatsAppClient;

/**
 * A demo WhatsApp channel with a few conversations, so the inbox and the
 * automation rules can be tried right away. Safe to run again.
 *
 *   php artisan tenants:seed --class="Database\Seeders\MessagingDemoSeeder" --tenants=demo
 */
class MessagingDemoSeeder extends Seeder
{
    public function run(InboundProcessor $inbound, MessageSender $sender, WhatsAppClient $client): void
    {
        if (Channel::query()->exists()) {
            return;
        }

        $sales = User::role(Roles::SALES_USER)->where('is_active', true)->first();

        $channel = Channel::query()->create([
            'name' => 'واتساب المبيعات',
            'driver' => Channel::DRIVER_FAKE,
            'display_phone' => '+966 11 000 0000',
            'default_country_code' => '966',
            'default_owner_id' => $sales?->id,
        ]);

        foreach ($client->templates($channel) as $template) {
            $channel->templates()->create([...$template, 'variables' => WhatsAppTemplate::countVariables($template['body'])]);
        }

        $receive = fn (string $from, string $name, string $text, int $minutesAgo) => $inbound->receive($channel, [
            'id' => 'wamid.demo.in.'.Str::uuid(),
            'from' => $from,
            'timestamp' => (string) now()->subMinutes($minutesAgo)->timestamp,
            'type' => 'text',
            'text' => ['body' => $text],
        ], $name);

        // An existing contact (linked automatically by number).
        $receive('966501112233', 'خالد العتيبي', 'السلام عليكم، وصلني عرض السعر. هل ممكن نضيف 5 مستخدمين؟', 95);
        $khaled = $receive('966501112233', 'خالد العتيبي', 'ومتى ممكن نبدأ التدريب؟', 90)?->conversation;

        if ($khaled !== null) {
            $sender->sendText($khaled, 'وعليكم السلام أستاذ خالد، أكيد. سأرسل لك عرضاً محدثاً اليوم، والتدريب ممكن يبدأ الأحد القادم.', $sales);
        }

        // A new number: becomes a new lead.
        $receive('966559990011', 'منصور الغامدي', 'مرحبا، عندنا شركة توزيع وعندنا 12 مندوب. نبي نظام CRM يربط الواتساب، كم السعر؟', 12);
    }
}
