<?php
// The PHP router sends admin page requests here. A page is sent only to
// a signed-in admin; nothing stored in the browser can change that decision.
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use XP\App;
use XP\Core\HttpException;

const PAGES = ['dashboard.html', 'events.html', 'bookings.html', 'payments.html', 'qr-scanner.html'];

function refuse(int $status, string $title, string $text): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $link = $status === 404 ? '../index.html' : '../pages/login.html';
    $label = $status === 404 ? 'Go to the homepage' : 'Go to login';
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>{$title} — X-Productions</title>
      <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Manrope:wght@400;500;600;700;800&display=swap">
      <link rel="stylesheet" href="../css/global.css">
      <link rel="stylesheet" href="../css/admin.css">
    </head>
    <body class="admin-page">
      <main class="admin__main" id="main">
        <div class="empty-box">
          <b>{$title}</b>
          <p>{$text}</p>
          <a class="btn btn--primary" href="{$link}">{$label}</a>
        </div>
      </main>
    </body>
    </html>
    HTML;
}

ini_set('display_errors', '0');
header_remove('X-Powered-By');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$page = strtolower(basename($path));
if (!in_array($page, PAGES, true)) {
    refuse(404, 'Page not found', 'There is no admin page at this address.');
    return;
}

try {
    $user = App::boot()->auth()->user();
} catch (HttpException $e) {
    refuse($e->status(), 'Admin portal unavailable', 'This address is not allowed.');
    return;
} catch (Throwable $e) {
    error_log(sprintf('X-Productions admin gate: %s at %s:%d', get_class($e), $e->getFile(), $e->getLine()));
    refuse(500, 'Admin portal unavailable', 'Please try again in a moment.');
    return;
}

if ($user === null || $user['role'] !== 'admin') {
    refuse(
        $user === null ? 401 : 403,
        'Admin sign-in required',
        $user === null ? 'Log in with an admin account to open this page.' : 'Your account does not have access to the admin portal.'
    );
    return;
}

header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__ . '/' . $page);
