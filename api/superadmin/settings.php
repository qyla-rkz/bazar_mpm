<?php
// api/superadmin/settings.php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_id']) || (strtolower($_SESSION['role']) !== 'super admin' && strtolower($_SESSION['role']) !== 'superadmin')) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

$envPath = __DIR__ . '/../../.env';

// Helper to parse .env file
function parseEnvFile($filePath) {
    $envVars = [];
    if (!file_exists($filePath)) {
        return $envVars;
    }
    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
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
        $envVars[$name] = $value;
    }
    return $envVars;
}

// Helper to update specific key=value in .env file preserving comments and formatting
function updateEnvKeys($filePath, array $updates) {
    if (!file_exists($filePath)) {
        touch($filePath);
    }
    $content = file_get_contents($filePath);
    foreach ($updates as $key => $value) {
        if ($value === null) continue;
        $key = strtoupper(trim($key));
        
        $formattedVal = $value;
        if (preg_match('/\s/', $formattedVal) && !(substr($formattedVal, 0, 1) === '"' && substr($formattedVal, -1) === '"')) {
            $formattedVal = '"' . addcslashes($formattedVal, '"') . '"';
        }
        
        $pattern = "/^(" . preg_quote($key, '/') . ")=(.*)$/m";
        if (preg_match($pattern, $content)) {
            $content = preg_replace($pattern, "{$key}={$formattedVal}", $content);
        } else {
            $content = rtrim($content) . "\n{$key}={$formattedVal}\n";
        }
    }
    return file_put_contents($filePath, $content) !== false;
}

// GET Settings & .env Data
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
        $dbSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        $dbSettings = [];
    }

    $envVars = parseEnvFile($envPath);
    $rawEnv = file_exists($envPath) ? file_get_contents($envPath) : '';

    $settings = [
        'maintenance_mode' => $dbSettings['maintenance_mode'] ?? '0',
        'nama_dekan'       => $dbSettings['nama_dekan'] ?? '',
        'app_url'          => !empty($dbSettings['app_url']) ? $dbSettings['app_url'] : ($envVars['APP_URL'] ?? ''),
        'smtp_host'        => !empty($dbSettings['smtp_host']) ? $dbSettings['smtp_host'] : ($envVars['SMTP_HOST'] ?? 'smtp.gmail.com'),
        'smtp_port'        => !empty($dbSettings['smtp_port']) ? $dbSettings['smtp_port'] : ($envVars['SMTP_PORT'] ?? '587'),
        'smtp_username'    => !empty($dbSettings['smtp_username']) ? $dbSettings['smtp_username'] : ($envVars['SMTP_USER'] ?? ''),
        'db_host'          => $envVars['DB_HOST'] ?? 'localhost',
        'db_port'          => $envVars['DB_PORT'] ?? '3306',
        'db_name'          => $envVars['DB_NAME'] ?? 'eict_desk',
        'db_user'          => $envVars['DB_USER'] ?? 'root'
    ];

    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'success',
        'message' => 'Berjaya mengambil tetapan',
        'data' => [
            'settings' => $settings,
            'env_vars' => $envVars,
            'raw_env'  => $rawEnv
        ]
    ]);
    exit;
}

// POST Save Settings or Raw .env
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Data tidak sah.']);
        exit;
    }

    // Action 1: Save Raw .env file directly
    if (isset($data['action']) && $data['action'] === 'save_raw_env') {
        if (!isset($data['raw_env'])) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Kandungan .env tidak disediakan.']);
            exit;
        }

        $raw = $data['raw_env'];
        if (file_exists($envPath)) {
            @copy($envPath, $envPath . '.bak');
        }

        if (file_put_contents($envPath, $raw) === false) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Gagal menulis ke fail .env. Sila semak kebenaran fail.']);
            exit;
        }

        // Re-sync with system_settings
        $newEnv = parseEnvFile($envPath);
        $syncKeys = [
            'app_url'       => $newEnv['APP_URL'] ?? null,
            'smtp_host'     => $newEnv['SMTP_HOST'] ?? null,
            'smtp_port'     => $newEnv['SMTP_PORT'] ?? null,
            'smtp_username' => $newEnv['SMTP_USER'] ?? null,
            'smtp_password' => $newEnv['SMTP_PASS'] ?? null,
        ];

        try {
            $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            foreach ($syncKeys as $k => $v) {
                if ($v !== null) {
                    $stmt->execute([$k, $v, $v]);
                }
            }

            // Audit Log
            $auditStmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)");
            $auditStmt->execute([
                $_SESSION['user_id'],
                'UPDATE_ENV_FILE',
                'Fail konfigurasi .env dikemas kini secara langsung'
            ]);
        } catch (Exception $e) {
            // non-fatal
        }

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'message' => 'Fail .env berjaya disimpan dan disegerakkan!']);
        exit;
    }

    // Action 1B: Save Tetapan Am Sistem only (maintenance mode) — tidak menyentuh fail .env
    if (isset($data['action']) && $data['action'] === 'save_general') {
        $mode = (isset($data['maintenance_mode']) && (string)$data['maintenance_mode'] === '1') ? '1' : '0';
        try {
            $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute(['maintenance_mode', $mode, $mode]);

            $auditStmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)");
            $auditStmt->execute([
                $_SESSION['user_id'],
                'UPDATE_SETTINGS',
                'Mod Penyelenggaraan ditukar kepada ' . ($mode === '1' ? 'Aktif' : 'Tidak Aktif')
            ]);

            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'message' => 'Tetapan am sistem berjaya disimpan.']);
        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Ralat menyimpan tetapan: ' . $e->getMessage()]);
        }
        exit;
    }

    // Action 2: Save Structured Form & sync with .env
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");

        $dbAllowed = ['maintenance_mode', 'app_url', 'smtp_host', 'smtp_port', 'smtp_username'];
        foreach ($dbAllowed as $key) {
            if (isset($data[$key])) {
                $val = trim($data[$key]);
                $stmt->execute([$key, $val, $val]);
            }
        }

        if (!empty($data['smtp_password'])) {
            $stmt->execute(['smtp_password', $data['smtp_password'], $data['smtp_password']]);
        }

        // Prepare updates for .env file
        $envUpdates = [];
        if (isset($data['app_url'])) {
            $envUpdates['APP_URL'] = rtrim(trim($data['app_url']), '/');
        }
        if (isset($data['smtp_host'])) {
            $envUpdates['SMTP_HOST'] = trim($data['smtp_host']);
        }
        if (isset($data['smtp_port'])) {
            $envUpdates['SMTP_PORT'] = trim($data['smtp_port']);
        }
        if (isset($data['smtp_username'])) {
            $envUpdates['SMTP_USER'] = trim($data['smtp_username']);
        }
        if (!empty($data['smtp_password'])) {
            $envUpdates['SMTP_PASS'] = $data['smtp_password'];
        }
        if (isset($data['db_host'])) {
            $envUpdates['DB_HOST'] = trim($data['db_host']);
        }
        if (isset($data['db_name'])) {
            $envUpdates['DB_NAME'] = trim($data['db_name']);
        }
        if (isset($data['db_user'])) {
            $envUpdates['DB_USER'] = trim($data['db_user']);
        }
        if (isset($data['db_pass']) && $data['db_pass'] !== '') {
            $envUpdates['DB_PASS'] = $data['db_pass'];
        }

        if (!empty($envUpdates)) {
            updateEnvKeys($envPath, $envUpdates);
        }

        // Audit Log
        $auditStmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)");
        $auditStmt->execute([
            $_SESSION['user_id'],
            'UPDATE_SETTINGS',
            'Tetapan sistem & konfigurasi .env dikemas kini'
        ]);

        $pdo->commit();

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'message' => 'Tetapan sistem dan fail .env berjaya disimpan.']);
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Ralat menyimpan tetapan: ' . $e->getMessage()]);
        exit;
    }
}
