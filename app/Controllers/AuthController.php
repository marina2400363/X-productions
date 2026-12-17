<?php
declare(strict_types=1);

namespace XP\Controllers;

use XP\App;
use XP\Core\HttpException;
use XP\Core\Request;
use XP\Core\Response;

final class AuthController
{
    public function __construct(private App $app)
    {
    }

    /** Who is signed in, plus the token the next POST must send. */
    public function me(Request $request): Response
    {
        return Response::json([
            'user' => $this->publicUser($this->app->auth()->user()),
            'csrfToken' => $this->app->csrf()->token(),
        ]);
    }

    public function register(Request $request): Response
    {
        $this->app->csrf()->check($request);
        $id = $this->app->authService()->register($request->json());
        return $this->signedIn($id, 201);
    }

    public function login(Request $request): Response
    {
        $this->app->csrf()->check($request);
        $id = $this->app->authService()->login($request->json(), $request->ip());
        return $this->signedIn($id, 200);
    }

    public function logout(Request $request): Response
    {
        $this->app->csrf()->check($request);
        $this->app->session->destroy();
        return Response::json(['user' => null]);
    }

    /**
     * window.XP_SESSION for the static pages, loaded with a script tag. It holds
     * no token, and only our own pages may load it.
     */
    public function sessionScript(Request $request): Response
    {
        $site = $request->header('sec-fetch-site');
        if ($site !== null && !in_array($site, ['same-origin', 'none'], true)) {
            throw new HttpException(403, 'Not available to other sites.');
        }
        // visitors without a cookie are signed out: no session is created for them
        $user = $this->app->session->hasCookie() ? $this->app->auth()->user() : null;
        $data = json_encode(
            ['user' => $this->publicUser($user)],
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        return Response::javascript("window.XP_SESSION = Object.freeze({$data});\n");
    }

    private function signedIn(int $userId, int $status): Response
    {
        $this->app->session->signIn($userId);
        return Response::json([
            'user' => $this->publicUser($this->app->auth()->user()),
            'csrfToken' => $this->app->csrf()->token(),
        ], $status);
    }

    private function publicUser(?array $user): ?array
    {
        return $user === null ? null : ['name' => $user['full_name'], 'email' => $user['email'], 'role' => $user['role']];
    }
}
