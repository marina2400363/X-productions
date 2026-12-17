<?php
declare(strict_types=1);

namespace XP\Repositories;

/** A null email means "every email from this address". */
interface LoginAttemptRepositoryInterface
{
    public function add(string $email, string $ip): int;

    public function count(?string $email, string $ip, int $windowSeconds): int;

    public function oldestAgeSeconds(?string $email, string $ip, int $windowSeconds): int;

    public function delete(int $id): void;

    public function clear(string $email, string $ip): void;

    public function prune(int $olderThanSeconds): void;
}
