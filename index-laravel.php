<?php
// TEST entry for the Laravel app (lives in ../laravel): /lvtest/* is routed
// here by .htaccess; the prefix is stripped so Laravel sees real paths.
// At cutover, index.php becomes this same shim without the prefix strip.
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$stripped = preg_replace('#^/lvtest#', '', $uri);
$_SERVER['REQUEST_URI'] = ($stripped === '' ? '/' : $stripped) . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
define('LARAVEL_START', microtime(true));
require __DIR__ . '/../laravel/vendor/autoload.php';
$app = require_once __DIR__ . '/../laravel/bootstrap/app.php';
$app->handleRequest(Illuminate\Http\Request::capture());
