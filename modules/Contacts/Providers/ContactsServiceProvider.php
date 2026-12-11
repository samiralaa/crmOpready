<?php

declare(strict_types=1);

namespace Modules\Contacts\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Support\Workspace;
use Modules\DocType\Registry\DocTypeRegistry;

/**
 * Organizations, contacts and products: shared master data that the CRM
 * uses now and the ERP will use later.
 */
class ContactsServiceProvider extends ServiceProvider
{
    public function boot(DocTypeRegistry $registry, Workspace $workspace): void
    {
        $registry->addPath(__DIR__.'/../DocTypes');
        $registry->addOptions(__DIR__.'/../Options/options.json');

        $workspace->addSection(
            key: 'customers',
            label: ['ar' => 'العملاء', 'en' => 'Customers'],
            icon: 'users',
            doctypes: ['Organization', 'Contact'],
            order: 20,
        );

        $workspace->addSection(
            key: 'catalog',
            label: ['ar' => 'المنتجات', 'en' => 'Products'],
            icon: 'box',
            doctypes: ['Product'],
            order: 30,
        );
    }
}
