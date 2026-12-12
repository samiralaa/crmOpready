<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Models\User;
use Modules\Platform\Actions\CreateTenant;
use Modules\Platform\Console\InstallCommand;
use Modules\Platform\Models\Tenant;

/*
 * Shared hosting: the databases are made in the hosting panel and the app
 * only uses them (it has no right to create databases there).
 */

function makeDatabase(string $name): void
{
    $quote = DB::connection()->getDriverName() === 'pgsql' ? '"' : '`';
    DB::statement("CREATE DATABASE {$quote}{$name}{$quote}");
}

function dropDatabase(string $name): void
{
    $quote = DB::connection()->getDriverName() === 'pgsql' ? '"' : '`';
    DB::statement("DROP DATABASE IF EXISTS {$quote}{$name}{$quote}");
}

it('creates a company in a database that already exists', function () {
    tenancy()->end();

    $connection = config('database.connections.'.config('database.default'));
    $name = 'panel_'.Str::lower(Str::random(10));
    makeDatabase($name);

    $tenant = app(CreateTenant::class)->handle(
        id: 'p'.Str::lower(Str::random(10)),
        name: 'شركة لوحة الاستضافة',
        domain: 'panel.localhost',
        adminName: 'سمير',
        adminEmail: 'owner@panel.test',
        adminPassword: 'secret-pass-1',
        database: ['database' => $name, 'username' => $connection['username'], 'password' => $connection['password']],
    );

    expect($tenant->database()->getName())->toBe($name)
        ->and($tenant->getInternal('create_database'))->toBeFalse();

    $tenant->run(function () {
        $owner = User::query()->where('email', 'owner@panel.test')->firstOrFail();

        expect(Hash::check('secret-pass-1', $owner->password))->toBeTrue()
            ->and($owner->hasRole('System Manager'))->toBeTrue()
            ->and(DB::table('automation_rules')->count())->toBe(6);
    });

    $tenant->delete();
    dropDatabase($name);
});

it('installs from the terminal on MySQL or MariaDB', function () {
    $driver = (string) config('tenancy.database.central_connection');

    if (! in_array($driver, ['mysql', 'mariadb'], true)) {
        $this->markTestSkipped('Runs when the tests use MySQL/MariaDB (DB_CONNECTION=mysql or mariadb).');
    }

    tenancy()->end();

    $base = config("database.connections.{$driver}");
    $connections = config('database.connections');
    $central = 'inst_c_'.Str::lower(Str::random(8));
    $company = 'inst_t_'.Str::lower(Str::random(8));
    makeDatabase($central);
    makeDatabase($company);

    $envDir = sys_get_temp_dir().'/devinar-install-'.Str::random(6);
    mkdir($envDir);
    file_put_contents("{$envDir}/.env", "APP_KEY=base64:x\nAPP_URL=https://localhost\nDB_CONNECTION=sqlite\n");
    $this->app->useEnvironmentPath($envDir);

    $password = 'p@ss #1 $x';

    $this->artisan(InstallCommand::class)
        ->expectsQuestion('Website address | عنوان الموقع', 'https://crm.example.test/')
        ->expectsQuestion('Host | الخادم', (string) $base['host'])
        ->expectsQuestion('Port', (string) $base['port'])
        ->expectsQuestion('Database name | اسم قاعدة البيانات', $central)
        ->expectsQuestion('Database user | مستخدم قاعدة البيانات', (string) $base['username'])
        ->expectsQuestion('Database password (hidden) | كلمة مرور قاعدة البيانات (مخفية)', (string) $base['password'])
        ->expectsQuestion('Database name | اسم قاعدة البيانات', $company)
        ->expectsQuestion('Database user | مستخدم قاعدة البيانات', (string) $base['username'])
        ->expectsQuestion('Database password (hidden) | كلمة مرور قاعدة البيانات (مخفية)', (string) $base['password'])
        ->expectsQuestion('Company name | اسم الشركة', 'شركة الاختبار')
        ->expectsQuestion('Your name | اسمك', 'سمير')
        ->expectsQuestion('Login email | إيميل الدخول', 'owner@example.test')
        ->expectsQuestion('Login password (8+ characters, hidden) | كلمة مرور الدخول (مخفية)', $password)
        ->expectsQuestion('Repeat the password | أعد كتابة كلمة المرور', $password)
        ->expectsConfirmation('Add demo data? | إضافة بيانات تجريبية؟', 'yes')
        ->expectsConfirmation('Install on crm.example.test now? | التثبيت دلوقتي؟', 'yes')
        ->expectsOutputToContain('owner+manager@example.test')
        ->assertSuccessful();

    $env = Dotenv\Dotenv::parse((string) file_get_contents("{$envDir}/.env"));

    expect($env['DB_DATABASE'])->toBe($central)
        ->and($env['DB_PASSWORD'])->toBe((string) $base['password'])
        ->and($env['APP_URL'])->toBe('https://crm.example.test')
        ->and(is_file(storage_path('installed.lock')))->toBeTrue();

    /** @var Tenant $tenant */
    $tenant = Tenant::query()->findOrFail('demo');

    expect($tenant->database()->getName())->toBe($company)
        ->and($tenant->domains()->value('domain'))->toBe('crm.example.test');

    $tenant->run(function () use ($password) {
        expect(Hash::check($password, (string) User::query()->where('email', 'owner@example.test')->value('password')))->toBeTrue()
            ->and(User::query()->count())->toBe(3)
            ->and(DB::table('crm_leads')->count())->toBeGreaterThan(0);
    });

    // Running it again stops at once.
    $this->artisan(InstallCommand::class)->assertFailed();

    tenancy()->end();
    @unlink(storage_path('installed.lock'));
    @unlink("{$envDir}/.env");
    @rmdir($envDir);
    config(['database.connections' => $connections, 'database.default' => $driver, 'tenancy.database.central_connection' => $driver]);
    DB::purge('mysql');
    DB::purge('mariadb');
    DB::setDefaultConnection($driver);
    dropDatabase($central);
    dropDatabase($company);
});
