<?php
declare(strict_types=1);

namespace XP\Controllers;

use XP\App;
use XP\Core\Request;
use XP\Core\Response;

/**
 * Event management. Every action needs a signed-in admin; every change also
 * needs the CSRF token. The role is checked first, so nobody else learns
 * anything about an event.
 */
final class AdminEventController
{
    private const MAX_BODY_BYTES = 65536;

    public function __construct(private App $app)
    {
    }

    public function index(Request $request): Response
    {
        $this->app->auth()->requireRole('admin');
        return Response::json(['events' => $this->app->adminEventService()->list()]);
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $this->app->auth()->requireRole('admin');
        return Response::json(['event' => $this->app->adminEventService()->show($params['slug'])]);
    }

    public function create(Request $request): Response
    {
        $input = $this->input($request);
        return Response::json(['event' => $this->app->adminEventService()->create($input)], 201);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        $input = $this->input($request);
        return Response::json(['event' => $this->app->adminEventService()->update($params['slug'], $input)]);
    }

    /** @param array<string,string> $params */
    public function status(Request $request, array $params): Response
    {
        $input = $this->input($request);
        return Response::json(['event' => $this->app->adminEventService()->changeStatus($params['slug'], $input)]);
    }

    /** Soft delete. @param array<string,string> $params */
    public function destroy(Request $request, array $params): Response
    {
        $input = $this->input($request);
        return Response::json(['event' => $this->app->adminEventService()->delete($params['slug'], $input)]);
    }

    private function input(Request $request): array
    {
        $this->app->auth()->requireRole('admin');
        $this->app->csrf()->check($request);
        return $request->json(self::MAX_BODY_BYTES);
    }
}
