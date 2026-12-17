<?php
declare(strict_types=1);

namespace XP\Core;

/**
 * PHP session with strict settings and our own time limits. Only the user id,
 * two timestamps and the CSRF token are ever stored in it.
 */
class Session
{
    private const NAME = 'XPSESSID';

    private bool $open = false;

    public function __construct(private array $config, private bool $https = false)
    {
    }

    public function hasCookie(): bool
    {
        return isset($_COOKIE[self::NAME]);
    }

    public function userId(): ?int
    {
        $this->start();
        return $_SESSION['uid'] ?? null;
    }

    /** A new session id on every sign-in, so an id planted earlier is useless. */
    public function signIn(int $userId): void
    {
        $this->start();
        session_regenerate_id(true);
        $_SESSION = ['uid' => $userId, 'created' => time(), 'seen' => time()];
    }

    public function destroy(): void
    {
        $this->start();
        $_SESSION = [];
        session_destroy();
        $this->open = false;
        if (!headers_sent()) {
            setcookie(self::NAME, '', ['expires' => 1] + $this->cookieOptions());
        }
    }

    public function get(string $key): mixed
    {
        $this->start();
        return $_SESSION[$key] ?? null;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    private function cookieOptions(): array
    {
        return [
            'path' => $this->config['cookie_path'],
            'secure' => $this->https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    private function start(): void
    {
        if ($this->open) {
            return;
        }
        $dir = $this->config['dir'];
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the session folder.');
        }
        session_name(self::NAME);
        session_save_path($dir);
        session_set_cookie_params(['lifetime' => 0] + $this->cookieOptions());
        if (!session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
            'cache_limiter' => '',
            'gc_maxlifetime' => (int) $this->config['absolute_seconds'],
        ])) {
            throw new \RuntimeException('Cannot start the session.');
        }
        $this->open = true;
        $this->enforceTimeLimits();
    }

    private function enforceTimeLimits(): void
    {
        if (!isset($_SESSION['uid'])) {
            return;
        }
        $now = time();
        if ($now - ($_SESSION['seen'] ?? 0) > $this->config['idle_seconds']
            || $now - ($_SESSION['created'] ?? 0) > $this->config['absolute_seconds']) {
            $_SESSION = [];
            session_regenerate_id(true);
            return;
        }
        $_SESSION['seen'] = $now;
    }
}
