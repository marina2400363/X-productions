<?php
declare(strict_types=1);

namespace XP\Repositories;

interface UserRepositoryInterface
{
    /** @return array{id:int,full_name:string,email:string,password_hash:string,role:string}|null */
    public function findByEmail(string $email): ?array;

    /** @return array{id:int,full_name:string,email:string,password_hash:string,role:string}|null */
    public function findById(int $id): ?array;

    /**
     * Creates a customer and returns the new id.
     *
     * @throws DuplicateEmailException
     */
    public function createCustomer(string $fullName, string $email, string $passwordHash): int;

    public function updatePasswordHash(int $id, string $passwordHash): void;
}
