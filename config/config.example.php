<?php
// Template only. database/setup.php creates config/config.local.php from these
// values with a random database password. config.local.php is ignored by Git.
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'xproductions',
        'user'     => 'xproductions_app',
        'password' => '',
    ],
    'session' => [
        // Separate from other XAMPP projects, outside the web folder and OneDrive
        'dir'              => 'C:/xampp/xproductions-sessions',
        'idle_seconds'     => 1800,      // signed out after 30 minutes of inactivity
        'absolute_seconds' => 28800,     // and after 8 hours in any case
        'cookie_path'      => '/xproductions/',
    ],
    // Host names the API answers to (protects against DNS rebinding)
    'allowed_hosts' => ['localhost', '127.0.0.1', '[::1]'],
    // Payment screenshots: outside the web folder and outside OneDrive
    'uploads_dir' => 'C:/xampp/xproductions-uploads',
];
