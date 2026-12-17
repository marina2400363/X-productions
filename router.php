<?php
declare(strict_types=1);

use XP\App;
use XP\Controllers\AuthController;
use XP\Core\{HttpException, Request, Response};

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
if (preg_match('~^/admin/[a-z-]+\.html$~D', $path)) {
    require __DIR__ . '/admin/gate.php';
    return;
}

// Only serve public assets. In particular, never serve session files or SQLite.
if ($path === '/' || preg_match('~^/(index\.html|pages/[a-z-]+\.html|js/[a-z-]+\.js|css/[a-z-]+\.css)$~D', $path)) {
    return false;
}
require __DIR__ . '/app/bootstrap.php';
try {
    $action = match ($_SERVER['REQUEST_METHOD'] . ' ' . $path) {
        'GET /api/session.js' => 'sessionScript',
        'GET /api/auth/me' => 'me',
        'POST /api/auth/login' => 'login',
        'POST /api/auth/register' => 'register',
        'POST /api/auth/logout' => 'logout',
        default => throw new HttpException(404, 'Page not found.'),
    };
    (new AuthController(App::boot()))->$action(new Request())->send();
} catch (HttpException $e) {
    if ($e->retry) {
        header('Retry-After: ' . $e->retry);
    }
    Response::json(['message' => $e->getMessage(), 'fields' => $e->fields], $e->status())->send();
} catch (Throwable $e) {
    error_log($e->getMessage());
    Response::json(['message' => 'Server unavailable. Please try again.'], 500)->send();
}
