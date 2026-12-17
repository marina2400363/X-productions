<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDO;
use PDOException;

final class UserRepository implements UserRepositoryInterface
{
    use Queries;

    private const COLUMNS = 'id, full_name, email, password_hash, role';

    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        return $this->one('SELECT ' . self::COLUMNS . ' FROM users WHERE email = ?', $email);
    }

    public function findById(int $id): ?array
    {
        return $this->one('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?', $id);
    }

    public function createCustomer(string $fullName, string $email, string $passwordHash): int
    {
        // role is deliberately not listed: SQLite defaults to customer
        try {
            $this->run(
                'INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)',
                [$fullName, $email, $passwordHash]
            );
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 19) {
                throw new DuplicateEmailException('Email already registered.', 0, $e);
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->run('UPDATE users SET password_hash = ? WHERE id = ?', [$passwordHash, $id]);
    }

    private function one(string $sql, string|int $value): ?array
    {
        $row = $this->run($sql, [$value])->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        return $row;
    }
}
