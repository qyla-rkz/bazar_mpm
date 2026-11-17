<?php
// api/superadmin/settings.php
session_start();
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');

// Semak kebenaran Super Admin
$userRole = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
if (!isset($_SESSION['user_id']) || $userRole !== 'Super Admin') {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Hanya Super Admin dibenarkan.']);
    exit;
}

$envPath = __DIR__ . '/../../.env';

// Helper parse fail .env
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

// =========================================================
// GET: AMBIL TETAPAN SISTEM & .ENV
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
        $dbSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Exception $e) {
        $dbSettings = [];
    }

    $envVars = parseEnvFile($envPath);
    $rawEnv = file_exists($envPath) ? file_get_contents($envPath) : '';

    $settings = [
        'maintenance_mode' => $dbSettings['maintenance_mode'] ?? '0'
    ];

    echo json_encode([
        'status' => 'success',
        'message' => 'Berjaya mengambil tetapan sistem.',
        'data' => [
            'settings' => $settings,
            'env_vars' => $envVars,
            'raw_env'  => $rawEnv
        ]
    ]);
    exit;
}

// =========================================================
// POST: SIMPAN TETAPAN / .ENV
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) {
        echo json_encode(['status' => 'error', 'message' => 'Data permintaan tidak sah.']);
        exit;
    }

    $action = $data['action'] ?? '';

    // 1. Simpan Tetapan Am (Mod Penyelenggaraan)
    if ($action === 'save_general') {
        $mode = (isset($data['maintenance_mode']) && (string)$data['maintenance_mode'] === '1') ? '1' : '0';
        try {
            $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute(['maintenance_mode', $mode, $mode]);

            echo json_encode([
                'status' => 'success', 
                'message' => 'Mod penyelenggaraan berjaya dikemaskini kepada: ' . ($mode === '1' ? 'Aktif (On)' : 'Tidak Aktif (Off)')
            ]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Ralat pangkalan data: ' . $e->getMessage()]);
        }
        exit;
    }

    // 2. Simpan Terus fail .env
    if ($action === 'save_raw_env') {
        if (!isset($data['raw_env'])) {
            echo json_encode(['status' => 'error', 'message' => 'Kandungan .env tidak disediakan.']);
            exit;
        }

        $raw = $data['raw_env'];

        // Cipta salinan sandaran .env.bak
        if (file_exists($envPath)) {
            @copy($envPath, $envPath . '.bak');
        }

        if (file_put_contents($envPath, $raw) === false) {
            echo json_encode(['status' => 'error', 'message' => 'Gagal menulis ke fail .env. Sila semak kebenaran fail/folder.']);
            exit;
        }

        echo json_encode([
            'status' => 'success', 
            'message' => 'Fail konfigurasi .env berjaya disimpan! Salinan sandaran (.env.bak) telah dicipta.'
        ]);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Tindakan tidak sah.']);
    exit;
}
