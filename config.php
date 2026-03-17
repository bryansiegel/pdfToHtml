<?php
// Load .env file
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
    }
}

define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_USER', $_ENV['DB_USER'] ?? '');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'ccsd_pdf_converter');

define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('OUTPUT_DIR', __DIR__ . '/output/');
define('IMAGES_DIR', __DIR__ . '/images/');
define('IMAGES_WEB', 'images/');
define('OUTPUT_WEB', 'output/');

define('MAX_FILE_SIZE', 50 * 1024 * 1024); // 50MB
define('PDFTOHTML_BIN', '/usr/bin/pdftohtml');

/**
 * Returns a stable token for the current user stored in a 1-year cookie.
 * If no cookie exists, a new cryptographically random token is generated and set.
 * This ties conversion history to the browser without requiring a login.
 */
function getUserToken(): string {
    $cookieName = 'ccsd_user_token';

    if (!empty($_COOKIE[$cookieName]) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE[$cookieName])) {
        return $_COOKIE[$cookieName];
    }

    $token = bin2hex(random_bytes(32)); // 64-char hex token
    setcookie($cookieName, $token, [
        'expires'  => time() + 60 * 60 * 24 * 365, // 1 year
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$cookieName] = $token; // available for rest of this request
    return $token;
}

function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $e) {
            die('Database connection failed: ' . $e->getMessage());
        }
    }
    return $pdo;
}
