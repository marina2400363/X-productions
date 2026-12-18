<?php
declare(strict_types=1);

namespace XP\Controllers;

use XP\App;
use XP\Core\Request;
use XP\Core\Response;

/** Public, read-only event endpoints. They need no session and set no cookie. */
final class EventController
{
    public function __construct(private App $app)
    {
    }

    public function index(Request $request): Response
    {
        return Response::json(['events' => $this->app->eventService()->list($request->query())]);
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        return Response::json(['event' => $this->app->eventService()->detail($params['slug'])]);
    }

    public function categories(Request $request): Response
    {
        return Response::json($this->app->eventService()->categories());
    }
}
