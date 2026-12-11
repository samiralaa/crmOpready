<?php

declare(strict_types=1);

namespace Modules\Core\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Core\Support\Workspace;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Users live in each tenant database and are modelled by the Core module.
        $this->app['config']->set('auth.providers.users.model', User::class);

        $this->app->singleton(Workspace::class);

        // Invitations: their own table and a 7-day expiry (reset links: 60 minutes).
        $this->app['config']->set('auth.passwords.invites', [
            'provider' => 'users',
            'table' => 'user_invitations',
            'expire' => 60 * 24 * 7,
            'throttle' => 0,
        ]);
    }

    public function boot(Workspace $workspace): void
    {
        $workspace->addSection(
            key: 'settings',
            label: ['ar' => 'الإعدادات', 'en' => 'Settings'],
            icon: 'settings',
            doctypes: [],
            order: 90,
        );

        $workspace->addLink('settings', ['ar' => 'المستخدمين والأدوار', 'en' => 'Users & roles'], '/app/settings/users', Roles::SYSTEM_MANAGER);
    }
}
