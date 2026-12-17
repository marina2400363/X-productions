<?php
declare(strict_types=1);

namespace XP\Core;

/** Every state-changing request must carry the token and come from our own pages. */
final class Csrf
{
    public function __construct(private Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get('csrf');
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf', $token);
        }
        return $token;
    }

    public function check(Request $request): void
    {
        $origin = $request->header('origin');
        if ($origin !== null) {
            $port = parse_url($origin, PHP_URL_PORT);
            $from = parse_url($origin, PHP_URL_HOST) . ($port ? ":{$port}" : '');
            if (strcasecmp($from, (string) $request->header('host')) !== 0) {
                throw new HttpException(403, 'This request came from another site.');
            }
        }
        $sent = $request->header('x-csrf-token') ?? '';
        $known = $this->session->get('csrf');
        if (!is_string($known) || $sent === '' || !hash_equals($known, $sent)) {
            throw new HttpException(403, 'Your session expired. Reload the page and try again.');
        }
    }
}
