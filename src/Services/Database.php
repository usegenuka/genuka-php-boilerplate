<?php

namespace App\Services;

use PDO;
use PDOException;

/**
 * Database service with SQLite and MySQL/MariaDB support
 */
class Database
{
    private static ?PDO $connection = null;

    /**
     * Get database connection (singleton)
     */
    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            $config = require __DIR__ . "/../../config/app.php";
            $dbConfig = $config["database"];
            $driver = $dbConfig["driver"] ?? "sqlite";

            try {
                if ($driver === "mysql") {
                    $dsn = \sprintf(
                        "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
                        $dbConfig["host"] ?? "localhost",
                        $dbConfig["port"] ?? "3306",
                        $dbConfig["name"] ?? "genuka_php",
                    );
                    self::$connection = new PDO(
                        $dsn,
                        $dbConfig["user"] ?? "root",
                        $dbConfig["password"] ?? "",
                    );
                } else {
                    // SQLite (default)
                    $dbPath =
                        __DIR__ .
                        "/../../" .
                        ($dbConfig["path"] ?? "database/database.sqlite");

                    // Ensure database directory exists
                    $dbDir = dirname($dbPath);
                    if (!is_dir($dbDir)) {
                        mkdir($dbDir, 0755, true);
                    }

                    self::$connection = new PDO("sqlite:$dbPath");
                }

                self::$connection->setAttribute(
                    PDO::ATTR_ERRMODE,
                    PDO::ERRMODE_EXCEPTION,
                );
                self::$connection->setAttribute(
                    PDO::ATTR_DEFAULT_FETCH_MODE,
                    PDO::FETCH_ASSOC,
                );

                // Initialize tables
                self::initTables($driver);
            } catch (PDOException $e) {
                throw new \RuntimeException(
                    "Database connection failed: " . $e->getMessage(),
                );
            }
        }

        return self::$connection;
    }

    /**
     * Initialize database tables
     */
    private static function initTables(string $driver): void
    {
        $sql =
            $driver === "mysql"
                ? "
                     CREATE TABLE IF NOT EXISTS companies (
                         id VARCHAR(255) PRIMARY KEY,
                         handle VARCHAR(255) UNIQUE,
                         name VARCHAR(255) NOT NULL,
                         description TEXT,
                         logo_url VARCHAR(500),
                         authorization_code VARCHAR(500),
                         access_token TEXT,
                         refresh_token TEXT,
                         token_expires_at DATETIME,
                         phone VARCHAR(50),
                         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                         updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                         INDEX idx_handle (handle)
                     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                 "
                : "
                     CREATE TABLE IF NOT EXISTS companies (
                         id TEXT PRIMARY KEY,
                         handle TEXT UNIQUE,
                         name TEXT NOT NULL,
                         description TEXT,
                         logo_url TEXT,
                         authorization_code TEXT,
                         access_token TEXT,
                         refresh_token TEXT,
                         token_expires_at TEXT,
                         phone TEXT,
                         created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                         updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                     )
                 ";

        self::$connection->exec($sql);
    }

    /**
     * Get current driver
     */
    public static function getDriver(): string
    {
        $config = require __DIR__ . "/../../config/app.php";
        return $config["database"]["driver"] ?? "sqlite";
    }

    /**
     * Reset connection (for testing)
     */
    public static function reset(): void
    {
        self::$connection = null;
    }
}
