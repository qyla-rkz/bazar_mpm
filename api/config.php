<?php
// api/config.php

function loadEnv($path) {
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0) continue;
        if (strpos($trimmed, '=') === false) continue;
        list($name, $value) = explode('=', $trimmed, 2);
        $name = trim($name);
        $value = trim($value);
        if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
            (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
            $value = substr($value, 1, -1);
        }
        putenv(sprintf('%s=%s', $name, $value));
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}

// Load .env file from the root directory
loadEnv(__DIR__ . '/../.env');

$db_host = $_ENV['DB_HOST'] ?? (getenv('DB_HOST') ?: 'localhost');
$db_port = $_ENV['DB_PORT'] ?? (getenv('DB_PORT') ?: '3306');
$db_name = $_ENV['DB_NAME'] ?? (getenv('DB_NAME') ?: 'bazar_mpm');
$db_user = $_ENV['DB_USER'] ?? (getenv('DB_USER') ?: 'root');
$db_pass = $_ENV['DB_PASS'] ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// MySQLi Connection (used by all existing bazar_mpm scripts)
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, (int)$db_port);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// Pastikan lajur no_kp wujud dalam jadual peniaga
try {
    $chkCol = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'no_kp'");
    if ($chkCol && $chkCol->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN no_kp VARCHAR(20) NULL AFTER nama");
    }
} catch (Throwable $e) {
    // Abaikan sekiranya jadual belum dicipta
}

// PDO Connection
try {
    $pdo = new PDO("mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Database connection error: " . $e->getMessage());
}

if (!function_exists('sanitizeOutput')) {
    function sanitizeOutput($data) {
        if (is_string($data)) {
            $trimmed = trim($data);
            if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $testJson = json_decode($data);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return $data;
                }
            }
            return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        }
        if (is_array($data)) {
            return array_map('sanitizeOutput', $data);
        }
        return $data;
    }
}

if (!function_exists('jsonResponse')) {
    function jsonResponse($status, $message, $data = []) {
        header('Content-Type: application/json');
        echo json_encode(array_merge([
            'status' => $status,
            'message' => $message
        ], $data));
        exit;
    }
}
