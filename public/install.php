<?php

/*
| One-time installer for shared hosting (cPanel) without a terminal.
|
| Open https://<your address>/install.php?token=<INSTALL_TOKEN from .env>.
| It checks the server, creates the databases (SQLite files), and creates
| the company on the address it is opened from. Afterwards it locks itself
| (storage/installed.lock) and tries to delete this file.
*/

declare(strict_types=1);

$root = dirname(__DIR__);
$lock = $root.'/storage/installed.lock';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');

if (is_file($lock)) {
    http_response_code(404);
    exit('Not found');
}

/** @return list<array{0: string, 1: bool, 2: string}> */
function devinar_requirements(string $root): array
{
    $checks = [['PHP 8.3 أو أحدث', PHP_VERSION_ID >= 80300, 'الإصدار الحالي '.PHP_VERSION.' — غيّره من MultiPHP Manager أو Select PHP Version']];

    foreach (['pdo_sqlite', 'sqlite3', 'mbstring', 'openssl', 'fileinfo', 'tokenizer', 'xml', 'ctype', 'json', 'curl', 'dom'] as $ext) {
        $checks[] = ["إضافة PHP: {$ext}", extension_loaded($ext), 'فعّلها من Select PHP Version → Extensions'];
    }

    foreach (['storage', 'storage/framework/sessions', 'storage/framework/views', 'storage/framework/cache', 'storage/logs', 'bootstrap/cache', 'database'] as $dir) {
        $path = $root.'/'.$dir;
        $checks[] = ["مجلد قابل للكتابة: {$dir}", is_dir($path) && is_writable($path), 'اضبط صلاحياته 755 من File Manager'];
    }

    $checks[] = ['ملف .env موجود', is_file($root.'/.env'), 'ملف .env لازم يكون جنب مجلد public'];
    $checks[] = ['مجلد vendor موجود', is_file($root.'/vendor/autoload.php'), 'فك الملف المضغوط كاملاً'];

    return $checks;
}

function devinar_page(string $title, string $body)
{
    echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>'.htmlspecialchars($title).'</title><style>'
        .'body{font-family:system-ui,"Segoe UI",Tahoma,sans-serif;background:#fafafa;color:#171717;margin:0;padding:32px 16px;font-size:14px}'
        .'.card{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:24px}'
        .'h1{font-size:20px;margin:0 0 16px}label{display:block;font-size:12px;color:#525252;margin:12px 0 4px}'
        .'input[type=text],input[type=email],input[type=password]{width:100%;box-sizing:border-box;height:36px;border:0;background:#f5f5f5;border-radius:6px;padding:0 10px;font:inherit}'
        .'button,.btn{display:inline-block;margin-top:18px;background:#171717;color:#fff;border:0;border-radius:6px;padding:10px 16px;font:inherit;cursor:pointer;text-decoration:none}'
        .'ul{list-style:none;padding:0;margin:0}li{padding:6px 0;border-bottom:1px solid #f0f0f0}.ok{color:#15803d}.bad{color:#b91c1c}.hint{color:#737373;font-size:12px}'
        .'.note{background:#f5f5f5;border-radius:6px;padding:10px;margin-top:12px;font-size:13px}code{direction:ltr;unicode-bidi:embed}'
        .'</style></head><body><div class="card"><h1>'.htmlspecialchars($title).'</h1>'.$body.'</div></body></html>';
    exit;
}

// 1) Server check (before loading Laravel, which needs PHP 8.3).
$failed = array_filter(devinar_requirements($root), function (array $c) { return ! $c[1]; });

if ($failed !== []) {
    $items = '';
    foreach (devinar_requirements($root) as [$label, $ok, $hint]) {
        $items .= '<li class="'.($ok ? 'ok' : 'bad').'">'.($ok ? '✓ ' : '✗ ').htmlspecialchars($label)
            .($ok ? '' : '<div class="hint">'.htmlspecialchars($hint).'</div>').'</li>';
    }

    devinar_page('السيرفر يحتاج تعديلات قبل التثبيت', '<ul>'.$items.'</ul><p class="hint">عدّل البنود الحمراء ثم حدّث الصفحة.</p>');
}

// 2) Load Laravel.
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$token = (string) env('INSTALL_TOKEN', '');
$given = (string) ($_POST['token'] ?? $_GET['token'] ?? '');

if (strlen($token) < 20 || ! hash_equals($token, $given)) {
    http_response_code(403);
    devinar_page('غير مسموح', '<p>افتح الصفحة بالرابط الذي فيه <code>?token=</code> كما في ملف <code>.env</code> (INSTALL_TOKEN).</p>');
}

$host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
$e = function (string $v): string { return htmlspecialchars($v, ENT_QUOTES); };

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    devinar_page('تثبيت Devinar CRM', '<p>سيتم إنشاء الشركة على هذا العنوان: <code>'.$e($host).'</code></p>'
        .'<form method="post"><input type="hidden" name="token" value="'.$e($given).'">'
        .'<label>اسم الشركة</label><input type="text" name="company" value="شركة تجريبية" required>'
        .'<label>اسم مدير النظام</label><input type="text" name="admin_name" value="مدير النظام" required>'
        .'<label>إيميل الدخول</label><input type="email" name="admin_email" required dir="ltr">'
        .'<label>كلمة المرور (8 أحرف على الأقل)</label><input type="password" name="admin_password" minlength="8" required dir="ltr">'
        .'<label><input type="checkbox" name="demo" value="1" checked> إضافة بيانات تجريبية (عملاء، صفقات، عرض سعر، محادثات واتساب) ومستخدمَين: مدير مبيعات ومندوب بنفس كلمة المرور</label>'
        .'<button type="submit">تثبيت</button></form>');
}

$email = trim((string) ($_POST['admin_email'] ?? ''));
$password = (string) ($_POST['admin_password'] ?? '');

if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || $host === '') {
    devinar_page('بيانات غير مكتملة', '<p>تأكد من الإيميل وأن كلمة المرور 8 أحرف على الأقل.</p><a class="btn" href="?token='.$e($given).'">رجوع</a>');
}

try {
    set_time_limit(300);

    Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);

    if (Modules\Platform\Models\Tenant::query()->whereKey('demo')->exists()) {
        throw new RuntimeException('الشركة موجودة بالفعل. لإعادة التثبيت احذف ملفات database/database.sqlite و database/tenantdemo أولاً.');
    }

    $tenant = app(Modules\Platform\Actions\CreateTenant::class)->handle(
        'demo',
        trim((string) ($_POST['company'] ?? '')) ?: 'شركة تجريبية',
        $host,
        trim((string) ($_POST['admin_name'] ?? '')) ?: 'مدير النظام',
        $email,
        $password
    );

    if (! empty($_POST['demo'])) {
        [$local, $domain] = explode('@', $email, 2);

        $tenant->run(function () use ($local, $domain, $password): void {
            Modules\Core\Models\User::query()->create(['name' => 'مدير المبيعات', 'email' => "{$local}+manager@{$domain}", 'password' => Illuminate\Support\Facades\Hash::make($password)])
                ->assignRole(Modules\Core\Support\Roles::SALES_MANAGER);
            Modules\Core\Models\User::query()->create(['name' => 'مندوب مبيعات', 'email' => "{$local}+sales@{$domain}", 'password' => Illuminate\Support\Facades\Hash::make($password)])
                ->assignRole(Modules\Core\Support\Roles::SALES_USER);

            (new Database\Seeders\DemoDataSeeder)->setContainer(app())->__invoke();
        });
    }

    file_put_contents($lock, date(DATE_ATOM).' '.$host."\n");
    @unlink(__FILE__);
} catch (Throwable $exception) {
    report($exception);
    devinar_page('لم يكتمل التثبيت', '<p class="bad">'.$e($exception->getMessage()).'</p><p class="hint">التفاصيل في storage/logs/laravel.log</p><a class="btn" href="?token='.$e($given).'">إعادة المحاولة</a>');
}

$users = empty($_POST['demo']) ? '' : '<div class="note">حسابات إضافية لنفس كلمة المرور:<br><code>'.$e(str_replace('@', '+manager@', $email)).'</code> (مدير مبيعات)<br><code>'.$e(str_replace('@', '+sales@', $email)).'</code> (مندوب)</div>';

devinar_page('تم التثبيت ✓', '<p>النظام جاهز على <code>'.$e($host).'</code>. سجّل الدخول بالإيميل وكلمة المرور اللي اخترتها.</p>'.$users
    .'<p class="hint">صفحة التثبيت اتقفلت ولن تعمل مرة أخرى.</p><a class="btn" href="/login">تسجيل الدخول</a>');
