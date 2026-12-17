<?php
declare(strict_types=1);

namespace XP\Controllers;

use XP\App;
use XP\Core\Request;
use XP\Core\Response;

/** Payment review, refunds, check-in and figures. Admins only; changes need the CSRF token. */
final class AdminBookingController
{
    public function __construct(private App $app)
    {
    }

    public function index(Request $request): Response
    {
        $this->app->auth()->requireRole('admin');
        return Response::json(['bookings' => $this->app->adminBookingService()->list($request->query())]);
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $this->app->auth()->requireRole('admin');
        return Response::json(['booking' => $this->app->adminBookingService()->detail($params['code'])]);
    }

    /** The screenshot itself, only ever through this check. @param array<string,string> $params */
    public function proof(Request $request, array $params): Response
    {
        $this->app->auth()->requireRole('admin');
        $file = $this->app->adminBookingService()->proof($params['code']);
        return Response::image($file['body'], $file['type']);
    }

    /** @param array<string,string> $params */
    public function approve(Request $request, array $params): Response
    {
        $admin = $this->adminChanging($request);
        return Response::json(['booking' => $this->app->adminBookingService()->approve($admin, $params['code'])]);
    }

    /** @param array<string,string> $params */
    public function reject(Request $request, array $params): Response
    {
        $admin = $this->adminChanging($request);
        return Response::json(['booking' => $this->app->adminBookingService()->reject($admin, $params['code'], $request->json())]);
    }

    /** @param array<string,string> $params */
    public function refund(Request $request, array $params): Response
    {
        $admin = $this->adminChanging($request);
        return Response::json(['booking' => $this->app->adminBookingService()->refund($admin, $params['code'])]);
    }

    public function checkIn(Request $request): Response
    {
        $admin = $this->adminChanging($request);
        return Response::json($this->app->adminBookingService()->checkIn($admin, $request->json()['ticket'] ?? null));
    }

    public function statistics(Request $request): Response
    {
        $this->app->auth()->requireRole('admin');
        return Response::json(['statistics' => $this->app->adminBookingService()->statistics()]);
    }

    /** The signed-in admin's id, once the role and the token are checked. */
    private function adminChanging(Request $request): int
    {
        $admin = $this->app->auth()->requireRole('admin');
        $this->app->csrf()->check($request);
        return $admin['id'];
    }
}
