<?php

declare(strict_types=1);

/*
| Front controller for shared hosting: only this folder (public_html) is on
| the web; the app itself sits next to it in ../crm, out of reach.
*/

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = dirname(__DIR__).'/crm';

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';

// Built assets (Vite manifest) are read from here, not from crm/public.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
