<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDO;

final class LoginAttemptRepository implements LoginAttemptRepositoryInterface
{
    use Queries;

    public function __construct(private PDO $pdo)
    {
    }

    public function add(string $email, string $ip): int
    {
        $this->run('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)', [$email, $ip]);
        return (int) $this->pdo->lastInsertId();
    }

    public function count(?string $email, string $ip, int $windowSeconds): int
    {
        return (int) $this->aggregate('COUNT(*)', $email, $ip, $windowSeconds);
    }

    public function oldestAgeSeconds(?string $email, string $ip, int $windowSeconds): int
    {
        return (int) $this->aggregate('unixepoch() - MIN(attempted_at)', $email, $ip, $windowSeconds);
    }

    public function delete(int $id): void
    {
        $this->run('DELETE FROM login_attempts WHERE id = ?', [$id]);
    }

    public function clear(string $email, string $ip): void
    {
        $this->run('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?', [$email, $ip]);
    }

    public function prune(int $olderThanSeconds): void
    {
        $this->run('DELETE FROM login_attempts WHERE attempted_at < unixepoch() - ?', [$olderThanSeconds]);
    }

    /** $select is one of the two fixed expressions above, never user input. */
    private function aggregate(string $select, ?string $email, string $ip, int $windowSeconds): mixed
    {
        $sql = "SELECT {$select} FROM login_attempts WHERE ip_address = ? AND attempted_at > unixepoch() - ?";
        $values = [$ip, $windowSeconds];
        if ($email !== null) {
            $sql .= ' AND email = ?';
            $values[] = $email;
        }
        return $this->run($sql, $values)->fetchColumn();
    }
}
