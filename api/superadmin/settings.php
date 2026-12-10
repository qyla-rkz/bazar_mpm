<?php
// api/superadmin/settings.php
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// Semak kebenaran Super Admin
requireStaffRole(['Super Admin'], '../../login_administrator.php', true);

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

    try {
        $stmtT = $pdo->query("SELECT * FROM tetapan_permohonan ORDER BY tahun DESC LIMIT 1");
        $tarikhPermohonan = $stmtT ? $stmtT->fetch(PDO::FETCH_ASSOC) : null;
    } catch (Exception $e) {
        $tarikhPermohonan = null;
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Berjaya mengambil tetapan sistem.',
        'data' => [
            'settings' => $settings,
            'tarikh_permohonan' => $tarikhPermohonan,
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
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') === false) {
        http_response_code(415);
        echo json_encode(['status' => 'error', 'message' => 'Content-Type mestilah application/json.']);
        exit;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) {
        echo json_encode(['status' => 'error', 'message' => 'Data permintaan tidak sah.']);
        exit;
    }

    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Token keselamatan (CSRF) tidak sah. Sila muat semula halaman.']);
        exit;
    }

    $action = $data['action'] ?? '';

    // 0. Simpan Gabungan Tetapan Am + Kawalan Tarikh & Masa Tutup Permohonan
    if ($action === 'save_combined') {
        $mode = (isset($data['maintenance_mode']) && (string)$data['maintenance_mode'] === '1') ? '1' : '0';
        $tahun = (int)($data['tahun'] ?? date('Y'));
        $tarikhMula = trim($data['tarikh_mula'] ?? '');
        $masaMula = trim($data['masa_mula'] ?? '08:00');
        $tarikhTutup = trim($data['tarikh_tutup'] ?? '');
        $masaTutup = trim($data['masa_tutup'] ?? '17:00');
        $status = ($mode === '1') ? 'Tidak Aktif' : 'Aktif';
        $catatan = trim($data['catatan'] ?? '');

        if ($tarikhMula === '' || $tarikhTutup === '') {
            echo json_encode(['status' => 'error', 'message' => 'Sila lengkapkan tarikh buka dan tarikh tutup.']);
            exit;
        }

        if (strlen($masaMula) === 5) $masaMula .= ':00';
        if (strlen($masaTutup) === 5) $masaTutup .= ':00';

        try {
            // 1. Simpan Mod Penyelenggaraan
            $stmtGen = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmtGen->execute(['maintenance_mode', $mode, $mode]);

            // 2. Simpan Tetapan Permohonan
            $stmt = $pdo->prepare("
                INSERT INTO tetapan_permohonan 
                    (tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, status, catatan)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    tarikh_mula = VALUES(tarikh_mula),
                    masa_mula = VALUES(masa_mula),
                    tarikh_tutup = VALUES(tarikh_tutup),
                    masa_tutup = VALUES(masa_tutup),
                    status = VALUES(status),
                    catatan = VALUES(catatan)
            ");
            $stmt->execute([$tahun, $tarikhMula, $masaMula, $tarikhTutup, $masaTutup, $status, $catatan]);

            // Selaraskan juga ke jadual maklumat jika ada
            try {
                $stmtM = $pdo->prepare("UPDATE maklumat SET tarikh_mula = ?, masa_mula = ?, tarikh_tutup = ?, masa_tutup = ?, status = ? WHERE tajuk LIKE ? OR YEAR(tarikh_mula) = ?");
                $likeT = "%" . $tahun . "%";
                $stmtM->execute([$tarikhMula, $masaMula, $tarikhTutup, $masaTutup, $status, $likeT, $tahun]);
            } catch (Exception $em) {}

            echo json_encode([
                'status' => 'success',
                'message' => 'Tetapan sistem berjaya disimpan! Mod Penyelenggaraan: ' . ($mode === '1' ? 'Aktif (On)' : 'Tidak Aktif (Off)') . ' | Permohonan ' . $tahun . ': ' . ($status === 'Aktif' ? 'Dibuka' : 'Ditutup')
            ]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => safeErrorMessage('Ralat pangkalan data. Sila cuba semula.', $e->getMessage())]);
        }
        exit;
    }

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
            echo json_encode(['status' => 'error', 'message' => safeErrorMessage('Ralat pangkalan data. Sila cuba semula.', $e->getMessage())]);
        }
        exit;
    }

    // 2. Simpan Kawalan Tarikh & Masa Tutup Permohonan / Kemas Kini
    if ($action === 'save_tarikh_permohonan') {
        $tahun = (int)($data['tahun'] ?? date('Y'));
        $tarikhMula = trim($data['tarikh_mula'] ?? '');
        $masaMula = trim($data['masa_mula'] ?? '08:00');
        $tarikhTutup = trim($data['tarikh_tutup'] ?? '');
        $masaTutup = trim($data['masa_tutup'] ?? '17:00');
        $status = trim($data['status'] ?? 'Aktif');
        $catatan = trim($data['catatan'] ?? '');

        if ($tarikhMula === '' || $tarikhTutup === '') {
            echo json_encode(['status' => 'error', 'message' => 'Sila lengkapkan tarikh buka dan tarikh tutup.']);
            exit;
        }

        if (strlen($masaMula) === 5) $masaMula .= ':00';
        if (strlen($masaTutup) === 5) $masaTutup .= ':00';

        try {
            $stmt = $pdo->prepare("
                INSERT INTO tetapan_permohonan 
                    (tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, status, catatan)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    tarikh_mula = VALUES(tarikh_mula),
                    masa_mula = VALUES(masa_mula),
                    tarikh_tutup = VALUES(tarikh_tutup),
                    masa_tutup = VALUES(masa_tutup),
                    status = VALUES(status),
                    catatan = VALUES(catatan)
            ");
            $stmt->execute([$tahun, $tarikhMula, $masaMula, $tarikhTutup, $masaTutup, $status, $catatan]);

            // Selaraskan juga ke jadual maklumat jika ada
            try {
                $stmtM = $pdo->prepare("UPDATE maklumat SET tarikh_mula = ?, masa_mula = ?, tarikh_tutup = ?, masa_tutup = ?, status = ? WHERE tajuk LIKE ? OR YEAR(tarikh_mula) = ?");
                $likeT = "%" . $tahun . "%";
                $stmtM->execute([$tarikhMula, $masaMula, $tarikhTutup, $masaTutup, $status, $likeT, $tahun]);
            } catch (Exception $em) {}

            echo json_encode([
                'status' => 'success',
                'message' => 'Tarikh & masa tutup kemas kini/permohonan tahun ' . $tahun . ' berjaya dikemaskini!'
            ]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => safeErrorMessage('Ralat pangkalan data. Sila cuba semula.', $e->getMessage())]);
        }
        exit;
    }

    // 3. Simpan Terus fail .env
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
