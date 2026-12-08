<?php
declare(strict_types=1);

// Database settings (override with environment variables if needed)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'barangay_residency');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

/**
 * Returns a shared PDO connection.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/**
 * Sends a JSON response and stops execution.
 */
function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Reads request body as JSON, falling back to form data.
 */
function input(): array
{
    $json = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($json) ? $json : $_POST;
}

/**
 * Ensures a user is logged in; returns the session user.
 */
function require_login(): array
{
    if (empty($_SESSION['user'])) {
        json_out(['error' => 'Please log in first.'], 401);
    }
    return $_SESSION['user'];
}

/**
 * Ensures the logged-in user is an admin.
 */
function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        json_out(['error' => 'Admins only.'], 403);
    }
    return $user;
}
