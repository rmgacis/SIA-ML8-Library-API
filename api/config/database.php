<?php
/**
 * Database connection settings.
 * XAMPP defaults: user "root" with an empty password.
 * Environment variables override these values (used when testing).
 */
define('DB_HOST', getenv('LIB_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('LIB_DB_PORT') ?: '3306');
define('DB_NAME', getenv('LIB_DB_NAME') ?: 'library_db');
define('DB_USER', getenv('LIB_DB_USER') ?: 'root');
define('DB_PASS', getenv('LIB_DB_PASS') !== false ? getenv('LIB_DB_PASS') : '');

/** How long an access token stays valid after login. */
define('TOKEN_LIFETIME_HOURS', 8);

/**
 * Returns a shared PDO connection to the library database.
 * Throws PDOException if the database cannot be reached (handled as HTTP 500).
 */
function getConnection(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
