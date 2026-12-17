<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;
use XP\Repositories\DuplicateEmailException;
use XP\Repositories\UserRepositoryInterface;

final class AuthService
{
    /** Verified when the email is unknown, so both failures take the same time. */
    public const DUMMY_HASH = '$2y$10$QSalOKzqDS70cZPPSOlH9evGwMCsDGPrKR5wQ5lcX7BnmPVweTjl2';

    public function __construct(private UserRepositoryInterface $users, private LoginThrottle $throttle)
    {
    }

    /** Creates a customer account. @return int the new user id */
    public function register(array $input): int
    {
        [$values, $errors] = Validator::register($input);
        if ($errors) {
            throw new HttpException(422, 'Please fix the highlighted fields.', $errors);
        }
        try {
            return $this->users->createCustomer(
                $values['name'],
                $values['email'],
                password_hash($values['password'], PASSWORD_DEFAULT)
            );
        } catch (DuplicateEmailException) {
            throw new HttpException(409, 'Please fix the highlighted fields.', [
                'email' => 'That email is already registered. Try logging in.',
            ]);
        }
    }

    /** @return int the id of the user who may now be signed in */
    public function login(array $input, string $ip): int
    {
        [$values, $errors] = Validator::login($input);
        if ($errors) {
            throw new HttpException(422, 'Please fix the highlighted fields.', $errors);
        }
        $this->throttle->reserve($values['email'], $ip);

        $user = $this->users->findByEmail($values['email']);
        $correct = password_verify($values['password'], $user['password_hash'] ?? self::DUMMY_HASH);
        if ($user === null || !$correct) {
            throw new HttpException(401, 'Email or password is incorrect.');
        }

        $this->throttle->succeeded($values['email'], $ip);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash($user['id'], password_hash($values['password'], PASSWORD_DEFAULT));
        }
        return $user['id'];
    }
}
