<?php
declare(strict_types=1);

namespace XP\Core;

final class Config
{
    /** config.example.php supplies the defaults; config.local.php overrides them. */
    public static function load(): array
    {
        $dir = __DIR__ . '/../../config';
        $config = require "{$dir}/config.example.php";
        if (is_file("{$dir}/config.local.php")) {
            $config = array_replace_recursive($config, require "{$dir}/config.local.php");
        }
        return self::testOverrides($config);
    }

    /**
     * The integration tests run PHP's built-in server and point it at a test
     * database. Apache never honours these variables.
     */
    private static function testOverrides(array $config): array
    {
        $database = getenv('XP_DB_NAME');
        if (PHP_SAPI !== 'cli-server' || $database === false) {
            return $config;
        }
        if (substr($database, -5) !== '_test') {
            throw new \RuntimeException('XP_DB_NAME must end in _test.');
        }
        $config['db']['name'] = $database;
        // tests never write into the real uploads folder
        $config['uploads_dir'] = getenv('XP_UPLOADS_DIR') ?: sys_get_temp_dir() . '/xp-test-uploads';
        $config['session']['cookie_path'] = '/';
        foreach (['XP_SESSIONS_DIR' => 'dir', 'XP_SESSION_IDLE' => 'idle_seconds', 'XP_SESSION_ABSOLUTE' => 'absolute_seconds'] as $env => $key) {
            $value = getenv($env);
            if ($value !== false) {
                $config['session'][$key] = $key === 'dir' ? $value : (int) $value;
            }
        }
        return $config;
    }
}
