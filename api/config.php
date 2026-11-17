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

// Pastikan lajur no_kp, google_picture, google_id wujud dalam jadual peniaga dan permohonan_bazar
try {
    $chkCol = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'no_kp'");
    if ($chkCol && $chkCol->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN no_kp VARCHAR(20) NULL AFTER nama");
    }
} catch (Throwable $e) {}

try {
    $chkColPic = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'google_picture'");
    if ($chkColPic && $chkColPic->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN google_picture VARCHAR(500) NULL AFTER email");
    }
} catch (Throwable $e) {}

try {
    $chkColGid = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'google_id'");
    if ($chkColGid && $chkColGid->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN google_id VARCHAR(100) NULL AFTER google_picture");
    }
} catch (Throwable $e) {}

try {
    $chkColAlamat = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'alamat'");
    if ($chkColAlamat && $chkColAlamat->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN alamat TEXT NULL AFTER email");
    }
} catch (Throwable $e) {}

try {
    $chkColMohon = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'mohon_padam'");
    if ($chkColMohon && $chkColMohon->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN mohon_padam TINYINT(1) DEFAULT 0");
        $conn->query("ALTER TABLE peniaga ADD COLUMN tarikh_mohon_padam DATETIME NULL");
        $conn->query("ALTER TABLE peniaga ADD COLUMN sebab_padam TEXT NULL");
        $conn->query("ALTER TABLE peniaga ADD COLUMN status_akaun VARCHAR(30) DEFAULT 'Aktif'");
    }
} catch (Throwable $e) {}

try {
    $chkCol2 = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'no_kp'");
    if ($chkCol2 && $chkCol2->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN no_kp VARCHAR(20) NULL AFTER nama_penuh");
    }
} catch (Throwable $e) {}

// Pastikan akaun superadmin dan staf 40016 wujud dengan kata laluan tepat
try {
    // 1. Super Admin (ICT_MPMUAR@2026 atau ict_mpmuar@2026)
    $chkSuper = $conn->query("SELECT id_pengguna, kata_laluan FROM pengguna WHERE id_staf = 'superadmin' LIMIT 1");
    if ($chkSuper && $chkSuper->num_rows > 0) {
        $sRow = $chkSuper->fetch_assoc();
        if (!password_verify('ICT_MPMUAR@2026', $sRow['kata_laluan']) && !password_verify('ict_mpmuar@2026', $sRow['kata_laluan'])) {
            $superHash = password_hash('ict_mpmuar@2026', PASSWORD_DEFAULT);
            $upSuper = $conn->prepare("UPDATE pengguna SET kata_laluan = ? WHERE id_staf = 'superadmin'");
            if ($upSuper) {
                $upSuper->bind_param("s", $superHash);
                $upSuper->execute();
            }
        }
    } else {
        $superHash = password_hash('ict_mpmuar@2026', PASSWORD_DEFAULT);
        $insSuper = $conn->prepare("INSERT INTO pengguna (id_staf, nama, jawatan, emel, kata_laluan, id_jabatan, peranan, status) VALUES ('superadmin', 'Super Admin ICT', 'Pegawai Teknologi Maklumat', 'ict@mpm.gov.my', ?, 10, 'Super Admin', 'Aktif')");
        if ($insSuper) {
            $insSuper->bind_param("s", $superHash);
            $insSuper->execute();
        }
    }

    // 2. Staf 40016 (16102003)
    $staf40016Hash = password_hash('16102003', PASSWORD_DEFAULT);
    $chk40016 = $conn->query("SELECT id_pengguna, kata_laluan, nama FROM pengguna WHERE id_staf = '40016' LIMIT 1");
    if ($chk40016 && $chk40016->num_rows > 0) {
        $row40016 = $chk40016->fetch_assoc();
        if (!password_verify('16102003', $row40016['kata_laluan'])) {
            $up40016 = $conn->prepare("UPDATE pengguna SET kata_laluan = ? WHERE id_staf = '40016'");
            if ($up40016) {
                $up40016->bind_param("s", $staf40016Hash);
                $up40016->execute();
            }
        }
        if ($row40016['nama'] === 'Staf Pelesenan MPM' || empty($row40016['nama'])) {
            $conn->query("UPDATE pengguna SET nama = 'Nurul Aqilah Khairuni' WHERE id_staf = '40016'");
        }
    } else {
        $ins40016 = $conn->prepare("INSERT INTO pengguna (id_staf, nama, jawatan, emel, kata_laluan, id_jabatan, peranan, status) VALUES ('40016', 'Nurul Aqilah Khairuni', 'Penolong Pegawai Pelesenan', '40016@mpm.gov.my', ?, 7, 'Admin', 'Aktif')");
        if ($ins40016) {
            $ins40016->bind_param("s", $staf40016Hash);
            $ins40016->execute();
        }
    }
} catch (Throwable $e) {}

// Pastikan sebarang ejaan Ramadhan ditukar kepada Ramadan
try {
    $conn->query("UPDATE maklumat SET tajuk = REPLACE(tajuk, 'Ramadhan', 'Ramadan'), keterangan = REPLACE(keterangan, 'Ramadhan', 'Ramadan') WHERE tajuk LIKE '%Ramadhan%' OR keterangan LIKE '%Ramadhan%'");
    $conn->query("UPDATE tetapan_permohonan SET tajuk_hebahan = REPLACE(tajuk_hebahan, 'Ramadhan', 'Ramadan'), teks_hebahan = REPLACE(teks_hebahan, 'Ramadhan', 'Ramadan') WHERE tajuk_hebahan LIKE '%Ramadhan%' OR teks_hebahan LIKE '%Ramadhan%'");
    $conn->query("UPDATE permohonan_bazar SET lokasi_bazar = REPLACE(lokasi_bazar, 'Ramadhan', 'Ramadan') WHERE lokasi_bazar LIKE '%Ramadhan%'");
    $conn->query("UPDATE lokasi_bazar SET nama_lokasi = REPLACE(nama_lokasi, 'Ramadhan', 'Ramadan') WHERE nama_lokasi LIKE '%Ramadhan%'");
} catch (Throwable $e) {}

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
