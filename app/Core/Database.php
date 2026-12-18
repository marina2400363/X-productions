<?php
declare(strict_types=1);

namespace XP\Core;

use PDO;

/** The website's only way into MariaDB: one PDO connection, limited account. */
final class Database
{
    private const SQL_MODE = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION';

    public static function connect(array $db): PDO
    {
        if (strtolower((string) $db['user']) === 'root' || $db['password'] === '') {
            throw new \RuntimeException('The website needs its own limited database account. Run database/setup.php.');
        }
        $pdo = new PDO(
            "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
            $db['user'],
            $db['password'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        $pdo->exec("SET SESSION sql_mode = '" . self::SQL_MODE . "'");
        $pdo->exec("SET SESSION time_zone = '+00:00'");
        return $pdo;
    }
}
