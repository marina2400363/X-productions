<?php
// Front controller: every /api request comes through here.
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use XP\App;
use XP\Controllers\AdminBookingController;
use XP\Controllers\AdminEventController;
use XP\Controllers\AuthController;
use XP\Controllers\BookingController;
use XP\Controllers\EventController;
use XP\Core\HttpException;
use XP\Core\Request;
use XP\Core\Response;
use XP\Core\Router;
use XP\Repositories\BusyException;

ini_set('display_errors', '0');

try {
    $app = App::boot();
    $auth = new AuthController($app);

    $router = new Router();
    $router->add('GET', 'auth/me', [$auth, 'me']);
    $router->add('GET', 'session.js', [$auth, 'sessionScript']);
    $router->add('POST', 'auth/register', [$auth, 'register']);
    $router->add('POST', 'auth/login', [$auth, 'login']);
    $router->add('POST', 'auth/logout', [$auth, 'logout']);

    $events = new EventController($app);
    $router->add('GET', 'events', [$events, 'index']);
    $router->add('GET', 'events/{slug}', [$events, 'show']);
    $router->add('GET', 'categories', [$events, 'categories']);

    $manage = new AdminEventController($app);
    $router->add('GET', 'admin/events', [$manage, 'index']);
    $router->add('POST', 'admin/events', [$manage, 'create']);
    $router->add('GET', 'admin/events/{slug}', [$manage, 'show']);
    $router->add('PUT', 'admin/events/{slug}', [$manage, 'update']);
    $router->add('DELETE', 'admin/events/{slug}', [$manage, 'destroy']);
    $router->add('PATCH', 'admin/events/{slug}/status', [$manage, 'status']);

    $bookings = new BookingController($app);
    $router->add('POST', 'bookings/hold', [$bookings, 'hold']);
    $router->add('GET', 'bookings', [$bookings, 'index']);
    $router->add('GET', 'bookings/{code}', [$bookings, 'show']);
    $router->add('POST', 'bookings/{code}/proof', [$bookings, 'uploadProof']);
    $router->add('GET', 'bookings/{code}/qr', [$bookings, 'ticket']);

    $review = new AdminBookingController($app);
    $router->add('GET', 'admin/bookings', [$review, 'index']);
    $router->add('GET', 'admin/bookings/{code}', [$review, 'show']);
    $router->add('GET', 'admin/bookings/{code}/proof', [$review, 'proof']);
    $router->add('POST', 'admin/bookings/{code}/approve', [$review, 'approve']);
    $router->add('POST', 'admin/bookings/{code}/reject', [$review, 'reject']);
    $router->add('POST', 'admin/bookings/{code}/refund', [$review, 'refund']);
    $router->add('POST', 'admin/check-in', [$review, 'checkIn']);
    $router->add('GET', 'admin/statistics', [$review, 'statistics']);

    $response = $router->dispatch(Request::fromGlobals());
} catch (HttpException $e) {
    $body = ['error' => $e->getMessage()] + ($e->fields() ? ['fields' => $e->fields()] : []);
    $headers = $e->retryAfter() === null ? [] : ['Retry-After' => (string) $e->retryAfter()];
    $response = Response::json($body, $e->status(), $headers);
} catch (BusyException $e) {
    $response = Response::json(['error' => 'Someone else is changing this right now. Try again.'], 409);
} catch (Throwable $e) {
    // the message can contain submitted values, so only its type and place are logged
    error_log(sprintf('X-Productions API: %s (%s) at %s:%d', get_class($e), $e->getCode(), $e->getFile(), $e->getLine()));
    $response = Response::json(['error' => 'Something went wrong. Please try again.'], 500);
}
$response->send();
