<?php

/**
 * Application configuration
 */

return [
    'env' => $_ENV['APP_ENV'] ?? 'local',
    'debug' => ($_ENV['APP_DEBUG'] ?? 'false') === 'true',
    'session_secret' => $_ENV['SESSION_SECRET'] ?? '',
    'url' => $_ENV['APP_URL'] ?? 'http://localhost:8000',

    'genuka' => [
        'url' => $_ENV['GENUKA_URL'] ?? 'https://api.genuka.com',
        'client_id' => $_ENV['GENUKA_CLIENT_ID'] ?? '',
        'client_secret' => $_ENV['GENUKA_CLIENT_SECRET'] ?? '',
        'redirect_uri' => $_ENV['GENUKA_REDIRECT_URI'] ?? 'http://localhost:8000/api/auth/callback',
    ],

    'database' => [
        // Driver: 'sqlite' (default) or 'mysql'
        'driver' => $_ENV['DB_DRIVER'] ?? 'sqlite',

        // SQLite settings
        'path' => $_ENV['DB_PATH'] ?? 'database/database.sqlite',

        // MySQL/MariaDB settings
        'host' => $_ENV['DB_HOST'] ?? 'localhost',
        'port' => $_ENV['DB_PORT'] ?? '3306',
        'name' => $_ENV['DB_NAME'] ?? 'genuka_php',
        'user' => $_ENV['DB_USER'] ?? 'root',
        'password' => $_ENV['DB_PASSWORD'] ?? '',
    ],
];
