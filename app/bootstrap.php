<?php
declare(strict_types=1);
namespace XP;

use PDO;
use XP\Core\{Session, Auth, Csrf};
use XP\Repositories\{UserRepository, LoginAttemptRepository};
use XP\Services\{AuthService, LoginThrottle};

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'XP\\')) {
        require __DIR__ . '/' . str_replace('\\', '/', substr($class, 3)) . '.php';
    }
});

final class App
{
    public Session $session;
    private UserRepository $users;

    private function __construct(private PDO $db, string $dir)
    {
        $this->session = new Session([
            'dir' => $dir . '/sessions', 'cookie_path' => '/',
            'idle_seconds' => 1800, 'absolute_seconds' => 28800,
        ], isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $this->users = new UserRepository($db);
    }

    public static function boot(): self
    {
        $dir = getenv('XP_DATA_DIR') ?: dirname(__DIR__) . '/var';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create data directory');
        }
        $db = new PDO('sqlite:' . $dir . '/xp.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY, full_name TEXT NOT NULL, email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'customer'
        );
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY, email TEXT NOT NULL, ip_address TEXT NOT NULL,
            attempted_at INTEGER NOT NULL DEFAULT (unixepoch())
        );");
        return new self($db, $dir);
    }

    public function auth(): Auth { return new Auth($this->session, $this->users); }
    public function csrf(): Csrf { return new Csrf($this->session); }
    public function authService(): AuthService
    {
        return new AuthService($this->users, new LoginThrottle(new LoginAttemptRepository($this->db)));
    }
}
