<?php
// Laravel front controller shim: the app lives in ../laravel (outside the
// web root); this file is its public/index.php with adjusted paths.
define('LARAVEL_START', microtime(true));
require __DIR__ . '/../laravel/vendor/autoload.php';
$app = require_once __DIR__ . '/../laravel/bootstrap/app.php';
$app->handleRequest(Illuminate\Http\Request::capture());
