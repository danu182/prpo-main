<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

if (PHP_OS_FAMILY === 'Windows') {
    putenv('SystemRoot=C:\Windows');
    putenv('WINDIR=C:\Windows');
    $_SERVER['SystemRoot'] = 'C:\Windows';
    $_SERVER['WINDIR']     = 'C:\Windows';
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
