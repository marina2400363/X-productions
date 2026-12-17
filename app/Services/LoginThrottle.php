<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;
use XP\Repositories\LoginAttemptRepositoryInterface;

/**
 * 5 wrong passwords for one email from one address, or 20 from one address,
 * within 15 minutes. The attempt is recorded BEFORE the password is checked, so
 * simultaneous guesses cannot slip past the limit.
 */
final class LoginThrottle
{
    public const PER_EMAIL = 5;
    public const PER_ADDRESS = 20;
    public const WINDOW_SECONDS = 900;

    public function __construct(private LoginAttemptRepositoryInterface $attempts)
    {
    }

    /** @throws HttpException 429 when the limit is reached */
    public function reserve(string $email, string $ip): void
    {
        $this->attempts->prune(86400);
        $id = $this->attempts->add($email, $ip);

        foreach ([[$email, self::PER_EMAIL], [null, self::PER_ADDRESS]] as [$who, $limit]) {
            if ($this->attempts->count($who, $ip, self::WINDOW_SECONDS) > $limit) {
                // a refused try is not counted, so it cannot extend the block
                $this->attempts->delete($id);
                $wait = max(1, self::WINDOW_SECONDS - $this->attempts->oldestAgeSeconds($who, $ip, self::WINDOW_SECONDS));
                $minutes = (int) ceil($wait / 60);
                throw new HttpException(429, "Too many attempts. Try again in {$minutes} minute" . ($minutes === 1 ? '' : 's') . '.', [], $wait);
            }
        }
    }

    public function succeeded(string $email, string $ip): void
    {
        $this->attempts->clear($email, $ip);
    }
}
