<?php

declare(strict_types=1);

namespace Modules\Platform\Console;

use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\Platform\Actions\CreateTenant;
use Modules\Platform\Models\Tenant;
use Modules\Platform\Support\EnvFile;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\note;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Installs on MySQL/MariaDB shared hosting, where the databases are made in
 * the hosting panel: one for the platform, one for the company. Asks for
 * everything (passwords hidden), writes .env, migrates, creates the company
 * and its first user, and optionally the demo data.
 */
class InstallCommand extends Command
{
    protected $signature = 'devinar:install';

    protected $description = 'Install on MySQL/MariaDB with databases made in the hosting panel';

    private const PROBE = 'devinar_install_probe';

    public function handle(CreateTenant $createTenant): int
    {
        $lock = storage_path('installed.lock');

        intro(' Devinar CRM — MySQL / MariaDB ');

        if (is_file($lock)) {
            error('Already installed (storage/installed.lock exists). | النظام متثبّت بالفعل.');

            return self::FAILURE;
        }

        $url = rtrim(text(
            label: 'Website address | عنوان الموقع',
            placeholder: 'https://example.com',
            default: str_contains((string) config('app.url'), 'localhost') ? '' : (string) config('app.url'),
            required: true,
            validate: fn (string $v): ?string => filter_var($v, FILTER_VALIDATE_URL) && preg_match('#^https?://#', $v) ? null : 'Start with https:// | لازم يبدأ بـ https://',
        ), '/');
        $domain = (string) parse_url($url, PHP_URL_HOST);

        note('1) Platform database | قاعدة بيانات المنصة');
        $central = $this->askDatabase(null);

        if ($central === null) {
            return self::FAILURE;
        }

        note('2) Company database (a second, empty one) | قاعدة بيانات الشركة (تانية وفاضية)');
        $company = $this->askDatabase($central);

        if ($company === null) {
            return self::FAILURE;
        }

        note('3) Company and first user | الشركة وأول مستخدم');
        $companyName = text(label: 'Company name | اسم الشركة', default: 'شركة تجريبية', required: true);
        $adminName = text(label: 'Your name | اسمك', default: 'مدير النظام', required: true);
        $email = text(
            label: 'Login email | إيميل الدخول',
            required: true,
            validate: fn (string $v): ?string => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Invalid email | إيميل غير صحيح',
        );

        do {
            $adminPassword = password(
                label: 'Login password (8+ characters, hidden) | كلمة مرور الدخول (مخفية)',
                required: true,
                validate: fn (string $v): ?string => strlen($v) >= 8 ? null : 'At least 8 characters | 8 أحرف على الأقل',
            );
            $same = password(label: 'Repeat the password | أعد كتابة كلمة المرور', required: true) === $adminPassword;

            if (! $same) {
                error('Passwords do not match | كلمتا المرور مختلفتان');
            }
        } while (! $same);

        $demo = confirm(
            label: 'Add demo data? | إضافة بيانات تجريبية؟',
            default: true,
            hint: 'Leads, deals, a quote, WhatsApp chats, a sales manager and a sales rep | عملاء وصفقات وعرض سعر ومحادثات ومستخدمين',
        );

        if (! confirm(label: "Install on {$domain} now? | التثبيت دلوقتي؟", default: true)) {
            return self::FAILURE;
        }

        try {
            $this->useCentral($central, $url);

            info('Creating platform tables… | إنشاء جداول المنصة…');
            $this->callSilently('migrate', ['--force' => true, '--database' => $central['driver']]);

            info('Creating the company… | إنشاء الشركة…');
            $tenant = $createTenant->handle(
                id: 'demo',
                name: $companyName,
                domain: $domain,
                adminName: $adminName,
                adminEmail: $email,
                adminPassword: $adminPassword,
                database: [
                    'database' => $company['database'],
                    'username' => $company['username'],
                    'password' => $company['password'],
                ],
            );

            $extra = $demo ? $this->demoData($tenant, $email, $adminPassword) : [];
        } catch (ValidationException $e) {
            error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            error($e->getMessage());

            return self::FAILURE;
        }

        file_put_contents($lock, date(DATE_ATOM).' '.$domain."\n");

        // The SQLite web installer must not stay reachable.
        if (is_file(public_path('install.php'))) {
            @unlink(public_path('install.php'));
        }

        outro("Done | تم ✔  {$url}/login");
        $this->line("  {$email}  (System Manager)");

        foreach ($extra as $line) {
            $this->line("  {$line}");
        }

        return self::SUCCESS;
    }

    /**
     * Asks for a database's details until it connects (or the user gives up).
     *
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}|null  $central
     * @return array{driver: string, host: string, port: string, database: string, username: string, password: string}|null
     */
    private function askDatabase(?array $central): ?array
    {
        $name = fn (string $v): ?string => preg_match('/^[A-Za-z0-9_]{1,64}$/', $v) ? null : 'Letters, digits and _ only | حروف وأرقام و _ فقط';

        // A retry keeps what was typed, so only the wrong part needs fixing.
        $last = ['host' => 'localhost', 'port' => '3306', 'database' => '', 'username' => ''];

        while (true) {
            if ($central === null) {
                $host = $last['host'] = text(label: 'Host | الخادم', default: $last['host'], required: true);
                $port = $last['port'] = text(label: 'Port', default: $last['port'], required: true, validate: fn (string $v): ?string => ctype_digit($v) ? null : 'Digits only');
            } else {
                [$host, $port] = [$central['host'], $central['port']];
            }

            $database = $last['database'] = text(
                label: 'Database name | اسم قاعدة البيانات',
                placeholder: 'u123456789_crm',
                default: $last['database'],
                required: true,
                validate: fn (string $v): ?string => $name($v) ?? ($central !== null && $v === $central['database'] ? 'Must be a different database | لازم تكون قاعدة تانية' : null),
            );
            $last['username'] = text(
                label: 'Database user | مستخدم قاعدة البيانات',
                default: $last['username'],
                hint: 'Enter = same as the database name | Enter = نفس اسم القاعدة',
                validate: fn (string $v): ?string => $v === '' ? null : $name($v),
            );
            $username = $last['username'] ?: $database;
            $password = password(label: 'Database password (hidden) | كلمة مرور قاعدة البيانات (مخفية)', required: true);

            $db = ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'database' => $database, 'username' => $username, 'password' => $password];
            $problem = $this->probe($db, $central === null);

            if ($problem === null) {
                return $db;
            }

            error($problem);

            if (! confirm(label: 'Try again? | تحاول تاني؟', default: true)) {
                return null;
            }
        }
    }

    /**
     * Connects and checks the database can be used; fills in the driver
     * (mysql or mariadb). Returns the problem, or null when it's fine.
     *
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $db
     */
    private function probe(array &$db, bool $isCentral): ?string
    {
        config(['database.connections.'.self::PROBE => $this->connectionConfig('mysql', $db)]);
        DB::purge(self::PROBE);

        try {
            /** @var Connection $connection */
            $connection = DB::connection(self::PROBE);
            $version = (string) $connection->scalar('select version()');
            $schema = $connection->getSchemaBuilder();
            $tables = count($schema->getTables($db['database']));
            $installed = $schema->hasTable('tenants') && $connection->table('tenants')->exists();
        } catch (Throwable $e) {
            return "Can't connect | مش قادر أتصل: ".$e->getMessage();
        } finally {
            DB::purge(self::PROBE);
        }

        $db['driver'] = str_contains(strtolower($version), 'mariadb') ? 'mariadb' : 'mysql';
        info("Connected | تم الاتصال ✔  ({$version})");

        if ($isCentral && $installed) {
            return 'This database already has an installation | القاعدة دي فيها تثبيت قبل كده';
        }

        if (! $isCentral && $tables > 0) {
            return "This database is not empty ({$tables} tables) | القاعدة دي مش فاضية";
        }

        if ($isCentral && $tables > 0 && ! confirm(label: "It has {$tables} other tables. Use it anyway? | فيها {$tables} جداول تانية، أكمل؟", default: false)) {
            return 'Choose an empty database | اختار قاعدة فاضية';
        }

        return null;
    }

    /**
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $db
     * @return array<string, mixed>
     */
    private function connectionConfig(string $driver, array $db): array
    {
        $template = (array) config("database.connections.{$driver}", config('database.connections.mysql'));

        return array_merge($template, [
            'driver' => $driver,
            'url' => null,
            'host' => $db['host'],
            'port' => $db['port'],
            'database' => $db['database'],
            'username' => $db['username'],
            'password' => $db['password'],
        ]);
    }

    /**
     * Saves the platform database to .env and switches this run to it.
     *
     * @param  array{driver: string, host: string, port: string, database: string, username: string, password: string}  $db
     */
    private function useCentral(array $db, string $url): void
    {
        EnvFile::set($this->laravel->environmentFilePath(), [
            'APP_URL' => $url,
            'DB_CONNECTION' => $db['driver'],
            'DB_HOST' => $db['host'],
            'DB_PORT' => $db['port'],
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => $db['password'],
        ]);

        config([
            'app.url' => $url,
            'database.default' => $db['driver'],
            "database.connections.{$db['driver']}" => $this->connectionConfig($db['driver'], $db),
            'tenancy.database.central_connection' => $db['driver'],
        ]);

        DB::purge($db['driver']);
        DB::setDefaultConnection($db['driver']);
    }

    /**
     * Same demo as the web installer: two more users with the same password,
     * and sample leads, deals, a quote and WhatsApp chats.
     *
     * @return list<string>
     */
    private function demoData(Tenant $tenant, string $email, string $password): array
    {
        info('Adding demo data… | إضافة البيانات التجريبية…');

        [$local, $domain] = explode('@', $email, 2);
        $manager = "{$local}+manager@{$domain}";
        $sales = "{$local}+sales@{$domain}";

        $tenant->run(function () use ($manager, $sales, $password): void {
            User::query()->create(['name' => 'مدير المبيعات', 'email' => $manager, 'password' => Hash::make($password)])
                ->assignRole(Roles::SALES_MANAGER);
            User::query()->create(['name' => 'مندوب مبيعات', 'email' => $sales, 'password' => Hash::make($password)])
                ->assignRole(Roles::SALES_USER);

            (new DemoDataSeeder)->setContainer(app())->__invoke();
        });

        return ["{$manager}  (Sales Manager)", "{$sales}  (Sales User)"];
    }
}
