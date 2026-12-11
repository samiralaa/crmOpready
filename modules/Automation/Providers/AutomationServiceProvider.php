<?php

declare(strict_types=1);

namespace Modules\Automation\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Automation\Listeners\QueueMatchingRules;
use Modules\Core\Support\Roles;
use Modules\Core\Support\Workspace;
use Modules\DocType\Events\DocumentSaved;
use Modules\DocType\Events\StatusChanged;
use Modules\Messaging\Events\WhatsAppMessageReceived;

class AutomationServiceProvider extends ServiceProvider
{
    public function boot(Workspace $workspace): void
    {
        $workspace->addLink('settings', ['ar' => 'قواعد الأتمتة', 'en' => 'Automation rules'], '/app/settings/automation', Roles::SYSTEM_MANAGER);

        Event::listen(DocumentSaved::class, [QueueMatchingRules::class, 'saved']);
        Event::listen(StatusChanged::class, [QueueMatchingRules::class, 'statusChanged']);
        Event::listen(WhatsAppMessageReceived::class, [QueueMatchingRules::class, 'whatsappReceived']);
    }
}
