<?php
declare(strict_types=1);

namespace XP\Core;

use XP\Repositories\UserRepositoryInterface;

/** Who is signed in. The role is read from the database on every request. */
final class Auth
{
    public function __construct(private Session $session, private UserRepositoryInterface $users)
    {
    }

    /** @return array{id:int,full_name:string,email:string,role:string}|null */
    public function user(): ?array
    {
        $id = $this->session->userId();
        if ($id === null) {
            return null;
        }
        $user = $this->users->findById($id);
        if ($user === null) {
            $this->session->destroy();
            return null;
        }
        unset($user['password_hash']);
        return $user;
    }

    public function requireUser(): array
    {
        $user = $this->user();
        if ($user === null) {
            throw new HttpException(401, 'Please log in.');
        }
        return $user;
    }

    public function requireRole(string $role): array
    {
        $user = $this->requireUser();
        if ($user['role'] !== $role) {
            throw new HttpException(403, 'You do not have access to this.');
        }
        return $user;
    }
}
