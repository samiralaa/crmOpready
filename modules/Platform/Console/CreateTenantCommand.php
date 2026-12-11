<?php

declare(strict_types=1);

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Actions\CreateTenant;

class CreateTenantCommand extends Command
{
    protected $signature = 'devinar:tenant
        {id : Short company id, e.g. demo (database becomes tenantdemo)}
        {domain : Company domain, e.g. demo.localhost}
        {--name= : Company display name}
        {--admin-name=System Manager : First user name}
        {--admin-email= : First user email}
        {--admin-password= : First user password (asked if omitted)}
        {--plan=starter : Subscription plan}';

    protected $description = 'Create a company (tenant) with its own database and first System Manager user';

    public function handle(CreateTenant $createTenant): int
    {
        $id = (string) $this->argument('id');
        $email = (string) ($this->option('admin-email') ?: $this->ask('First user email', "admin@{$this->argument('domain')}"));
        $password = (string) ($this->option('admin-password') ?: $this->secret('First user password'));

        try {
            $tenant = $createTenant->handle(
                id: $id,
                name: (string) ($this->option('name') ?: $id),
                domain: (string) $this->argument('domain'),
                adminName: (string) $this->option('admin-name'),
                adminEmail: $email,
                adminPassword: $password,
                plan: (string) $this->option('plan'),
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->components->info("Company [{$tenant->id}] is ready at http://{$this->argument('domain')}");

        return self::SUCCESS;
    }
}
