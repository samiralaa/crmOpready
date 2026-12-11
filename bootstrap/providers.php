<?php

declare(strict_types=1);
use App\Providers\AppServiceProvider;
use Modules\AI\Providers\AIServiceProvider;
use Modules\Automation\Providers\AutomationServiceProvider;
use Modules\Contacts\Providers\ContactsServiceProvider;
use Modules\Core\Providers\CoreServiceProvider;
use Modules\CRM\Providers\CRMServiceProvider;
use Modules\DocType\Providers\DocTypeServiceProvider;
use Modules\Messaging\Providers\MessagingServiceProvider;
use Modules\Platform\Providers\PlatformServiceProvider;
use Modules\Platform\Providers\TenancyServiceProvider;

return [
    AppServiceProvider::class,

    // Platform core (central database, tenancy)
    PlatformServiceProvider::class,
    TenancyServiceProvider::class,

    // Tenant core and the DocType engine
    CoreServiceProvider::class,
    DocTypeServiceProvider::class,

    // Shared master data and apps
    ContactsServiceProvider::class,
    CRMServiceProvider::class,

    // Engagement: WhatsApp inbox and automation rules
    MessagingServiceProvider::class,
    AutomationServiceProvider::class,
    AIServiceProvider::class,
];
