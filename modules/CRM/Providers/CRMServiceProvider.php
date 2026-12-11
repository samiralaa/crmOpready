<?php

declare(strict_types=1);

namespace Modules\CRM\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Support\Workspace;
use Modules\CRM\Listeners\ApplyDealRules;
use Modules\CRM\Listeners\CalculateQuoteTotals;
use Modules\CRM\Listeners\ConvertQualifiedLead;
use Modules\DocType\Events\DocumentSaving;
use Modules\DocType\Events\StatusChanged;
use Modules\DocType\Registry\DocTypeRegistry;

class CRMServiceProvider extends ServiceProvider
{
    public function boot(DocTypeRegistry $registry, Workspace $workspace): void
    {
        $registry->addPath(__DIR__.'/../DocTypes');
        $registry->addOptions(__DIR__.'/../Options/options.json');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'crm');

        $workspace->addSection(
            key: 'sales',
            label: ['ar' => 'المبيعات', 'en' => 'Sales'],
            icon: 'chart',
            doctypes: ['Lead', 'Deal', 'Quote', 'Activity'],
            order: 10,
        );

        $workspace->addLink('sales', ['ar' => 'تقرير المبيعات', 'en' => 'Sales report'], '/app/reports/sales');
        $workspace->addDocTypes('settings', ['LostReason']);

        // Business logic lives in plain listeners on the engine's events.
        Event::listen(DocumentSaving::class, ApplyDealRules::class);
        Event::listen(DocumentSaving::class, CalculateQuoteTotals::class);
        Event::listen(StatusChanged::class, ConvertQualifiedLead::class);
    }
}
