<?php
declare(strict_types=1);

namespace XP\Controllers;

use XP\App;
use XP\Core\Request;
use XP\Core\Response;

/** Customer booking. Needs a signed-in customer and, to change anything, the CSRF token. */
final class BookingController
{
    public function __construct(private App $app)
    {
    }

    public function index(Request $request): Response
    {
        $user = $this->app->auth()->requireRole('customer');
        return Response::json(['bookings' => $this->app->bookingService()->list($user['id'])]);
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $user = $this->app->auth()->requireRole('customer');
        return Response::json(['booking' => $this->app->bookingService()->detail($user['id'], $params['code'])]);
    }

    /** The QR ticket as an SVG picture. @param array<string,string> $params */
    public function ticket(Request $request, array $params): Response
    {
        $user = $this->app->auth()->requireRole('customer');
        return Response::image($this->app->bookingService()->ticket($user['id'], $params['code']), 'image/svg+xml');
    }

    /** multipart/form-data with the file in "screenshot". @param array<string,string> $params */
    public function uploadProof(Request $request, array $params): Response
    {
        $user = $this->app->auth()->requireRole('customer');
        $this->app->csrf()->check($request);
        [$booking, $stored] = $this->app->bookingService()->submitProof($user['id'], $params['code'], $request->file('screenshot'));
        return Response::json(['booking' => $booking], $stored ? 201 : 200);
    }

    /** Reserves the chosen tickets: 201 when new, 200 when the hold already exists. */
    public function hold(Request $request): Response
    {
        $user = $this->app->auth()->requireRole('customer');
        $this->app->csrf()->check($request);
        [$booking, $created] = $this->app->bookingService()->hold($user['id'], $request->json());
        return Response::json(['booking' => $booking], $created ? 201 : 200);
    }
}
