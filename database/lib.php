<?php
// Shared helpers for the command-line database tools and tests.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}

const XP_ROOT = __DIR__ . '/..';
const XP_SQL_MODE = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_DATE,NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION';

/** config.local.php when it exists, otherwise the committed template. */
function xp_config(): array
{
    $local = XP_ROOT . '/config/config.local.php';
    return require (is_file($local) ? $local : XP_ROOT . '/config/config.example.php');
}

/** One connection with the settings every part of the application must use. */
function xp_connect(string $user, string $password, ?string $database = null): PDO
{
    $db = xp_config()['db'];
    $dsn = "mysql:host={$db['host']};port={$db['port']};charset=utf8mb4";
    if ($database !== null) {
        $dsn .= ";dbname={$database}";
    }
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET SESSION sql_mode = '" . XP_SQL_MODE . "'");
    $pdo->exec("SET SESSION time_zone = '+00:00'");
    return $pdo;
}

/** Administrator connection. XAMPP's default is root with an empty password. */
function xp_admin(?string $database = null): PDO
{
    return xp_connect(
        getenv('XP_DB_ADMIN_USER') ?: 'root',
        getenv('XP_DB_ADMIN_PASSWORD') ?: '',
        $database
    );
}

/** Splits a SQL file into statements, honouring DELIMITER lines. */
function xp_split_sql(string $sql): array
{
    $statements = [];
    $delimiter = ';';
    $buffer = '';
    foreach (preg_split('/\r\n|\n|\r/', $sql) as $line) {
        $trimmed = trim($line);
        if (strncmp($trimmed, '--', 2) === 0) {
            continue;
        }
        if (preg_match('/^DELIMITER\s+(\S+)$/i', $trimmed, $m)) {
            $delimiter = $m[1];
            continue;
        }
        $buffer .= $line . "\n";
        $end = rtrim($buffer);
        if (substr($end, -strlen($delimiter)) === $delimiter) {
            $statement = trim(substr($end, 0, -strlen($delimiter)));
            if ($statement !== '') {
                $statements[] = $statement;
            }
            $buffer = '';
        }
    }
    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }
    return $statements;
}

function xp_run_sql(PDO $pdo, string $sql, string $label): void
{
    foreach (xp_split_sql($sql) as $i => $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            throw new RuntimeException("{$label}, statement " . ($i + 1) . ': ' . $e->getMessage(), 0, $e);
        }
    }
}

/** --name=value and --flag options. */
function xp_options(array $argv): array
{
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $arg, $m)) {
            $options[$m[1]] = $m[2] ?? true;
        }
    }
    return $options;
}

function xp_database_name(array $options): string
{
    $name = $options['database'] ?? '';
    if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{2,40}$/', $name)) {
        fwrite(STDERR, "Give the database, for example --database=xproductions_test\n");
        exit(2);
    }
    return $name;
}

/**
 * Applies every file in database/migrations in name order. Each one is written
 * so that running it again changes nothing.
 */
function xp_migrate(PDO $pdo, string $database): void
{
    foreach (glob(__DIR__ . '/migrations/*.sql') as $file) {
        $sql = str_replace('{{DB}}', $database, file_get_contents($file));
        xp_run_sql($pdo, $sql, basename($file));
        echo 'applied migrations/' . basename($file) . "\n";
    }
}
