<?php
declare(strict_types=1);

namespace XP\Services;

/**
 * Server-side copy of the SRS rules F-01 and F-02, with the same messages as
 * js/auth.js. Each method returns [clean values, errors keyed by field].
 */
final class Validator
{
    private const EMAIL = '/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u';
    private const MAX_PASSWORD_BYTES = 72;     // bcrypt ignores anything longer

    /** @return array{0:array{name:string,email:string,password:string},1:array<string,string>} */
    public static function register(array $input): array
    {
        $name = trim(self::text($input, 'name'));
        [$login, $errors] = self::login($input);

        $length = mb_strlen($name);
        if ($length < 2) {
            $errors['name'] = 'Please enter your full name.';
        } elseif ($length > 100 || preg_match('/\p{C}/u', $name)) {
            $errors['name'] = 'Use a name of up to 100 ordinary characters.';
        }

        $confirm = self::text($input, 'confirm');
        if ($confirm === '') {
            $errors['confirm'] = 'Please repeat your password.';
        } elseif ($confirm !== $login['password']) {
            $errors['confirm'] = "The passwords don't match.";
        }
        if (($input['terms'] ?? null) !== true) {
            $errors['terms'] = 'Please accept the terms to continue.';
        }
        return [['name' => $name] + $login, $errors];
    }

    /** @return array{0:array{email:string,password:string},1:array<string,string>} */
    public static function login(array $input): array
    {
        $email = mb_strtolower(trim(self::text($input, 'email')));
        $password = self::text($input, 'password');     // never trimmed
        $errors = [];

        if ($email === '') {
            $errors['email'] = 'Please enter your email address.';
        } elseif (mb_strlen($email) > 254 || !preg_match(self::EMAIL, $email)) {
            $errors['email'] = "That email doesn't look right. Example: name@example.com";
        }

        if ($password === '') {
            $errors['password'] = 'Please enter a password.';
        } elseif (mb_strlen($password) < 8) {
            $errors['password'] = 'Use at least 8 characters.';
        } elseif (strlen($password) > self::MAX_PASSWORD_BYTES || str_contains($password, "\0")) {
            $errors['password'] = 'Use at most 72 characters.';
        }
        return [['email' => $email, 'password' => $password], $errors];
    }

    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }
}
