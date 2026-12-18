<?php
declare(strict_types=1);

namespace XP;

use PDO;
use XP\Core\Auth;
use XP\Core\Config;
use XP\Core\Csrf;
use XP\Core\Database;
use XP\Core\HttpException;
use XP\Core\Session;
use XP\Repositories\BookingAdminRepository;
use XP\Repositories\BookingRepository;
use XP\Repositories\EventAdminRepository;
use XP\Repositories\EventRepository;
use XP\Repositories\LoginAttemptRepository;
use XP\Repositories\UserRepository;
use XP\Services\AdminBookingService;
use XP\Services\AdminEventService;
use XP\Services\AuthService;
use XP\Services\BookingService;
use XP\Services\EventService;
use XP\Services\LoginThrottle;
use XP\Services\ProofStorage;
use XP\Services\TicketStock;

/** Builds the shared objects once per request. */
final class App
{
    private ?PDO $pdo = null;

    private function __construct(public array $config, public Session $session)
    {
    }

    public static function boot(): self
    {
        ini_set('display_errors', '0');                 // never show details to visitors
        ini_set('zend.exception_ignore_args', '1');     // keep passwords out of traces
        $config = Config::load();

        $host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
        if (!in_array($host, $config['allowed_hosts'], true)) {
            throw new HttpException(400, 'Unknown host.');
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        return new self($config, new Session($config['session'], $https));
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= Database::connect($this->config['db']);
    }

    public function users(): UserRepository
    {
        return new UserRepository($this->pdo());
    }

    public function authService(): AuthService
    {
        return new AuthService($this->users(), new LoginThrottle(new LoginAttemptRepository($this->pdo())));
    }

    public function eventService(): EventService
    {
        return new EventService(new EventRepository($this->pdo()), $this->ticketStock());
    }

    public function adminEventService(): AdminEventService
    {
        return new AdminEventService(new EventAdminRepository($this->pdo()), $this->ticketStock());
    }

    public function bookingService(): BookingService
    {
        return new BookingService(
            $this->bookingRepository(),
            new EventRepository($this->pdo()),
            $this->proofStorage(),
            $this->ticketStock()
        );
    }

    public function adminBookingService(): AdminBookingService
    {
        return new AdminBookingService(
            $this->bookingRepository(),
            new BookingAdminRepository($this->pdo()),
            $this->proofStorage(),
            $this->ticketStock()
        );
    }

    private function bookingRepository(): BookingRepository
    {
        return new BookingRepository($this->pdo());
    }

    private function proofStorage(): ProofStorage
    {
        return new ProofStorage($this->config['uploads_dir']);
    }

    private function ticketStock(): TicketStock
    {
        return new TicketStock($this->bookingRepository());
    }

    public function auth(): Auth
    {
        return new Auth($this->session, $this->users());
    }

    public function csrf(): Csrf
    {
        return new Csrf($this->session);
    }
}
