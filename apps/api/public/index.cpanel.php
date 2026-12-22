<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// GoDaddy serves this app under /api (main domain) and sometimes as api. subdomain
// with an extra /api in the path. Normalize so Laravel always sees /login, /dashboard, /up.
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$query = parse_url($uri, PHP_URL_QUERY);
if ($path === '/api' || str_starts_with($path, '/api/')) {
    $path = substr($path, 4);
    if ($path === '' || $path === false) {
        $path = '/';
    }
    $_SERVER['REQUEST_URI'] = $path.($query ? ('?'.$query) : '');
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
}

require __DIR__.'/../../nirmaan/apps/api/vendor/autoload.php';

$app = require_once __DIR__.'/../../nirmaan/apps/api/bootstrap/app.php';

$app->handleRequest(Request::capture());
