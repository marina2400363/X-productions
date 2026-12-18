<?php
declare(strict_types=1);

namespace XP\Core;

final class Router
{
    /** @var array<string,array<string,callable>> path => method => handler */
    private array $routes = [];

    /** A path may hold placeholders such as events/{slug}; each matches one segment. */
    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[$path][$method] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        [$methods, $params] = $this->find($request->path());
        if ($methods === null) {
            throw new HttpException(404, 'Not found.');
        }
        $handler = $methods[$request->method()] ?? null;
        if ($handler === null) {
            throw new HttpException(405, 'Method not allowed.');
        }
        return $handler($request, $params);
    }

    /** @return array{0:?array<string,callable>,1:array<string,string>} */
    private function find(string $path): array
    {
        if (isset($this->routes[$path]) && !str_contains($path, '{')) {
            return [$this->routes[$path], []];
        }
        foreach ($this->routes as $route => $methods) {
            if (!str_contains($route, '{')) {
                continue;
            }
            $pattern = preg_replace('/\\\\\{([a-z]+)\\\\\}/', '(?<$1>[^/]+)', preg_quote($route, '#'));
            if (preg_match("#^{$pattern}$#D", $path, $match)) {
                return [$methods, array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }
        return [null, []];
    }
}
