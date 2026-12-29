<?php
// api/config.php
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/security_helpers.php';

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

// Pengurusan Persekitaran & Mod Debug (APP_ENV / APP_DEBUG)
$app_env = strtolower(trim((string)($_ENV['APP_ENV'] ?? (getenv('APP_ENV') ?: 'production'))));
$app_debug_raw = strtolower(trim((string)($_ENV['APP_DEBUG'] ?? (getenv('APP_DEBUG') !== false ? getenv('APP_DEBUG') : 'false'))));
$app_debug = ($app_env !== 'production') && in_array($app_debug_raw, ['1', 'true', 'yes', 'on'], true);

if (!defined('APP_ENV')) {
    define('APP_ENV', $app_env);
}
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', $app_debug);
}

if (!function_exists('isAppDebug')) {
    function isAppDebug(): bool {
        return defined('APP_DEBUG') && APP_DEBUG === true;
    }
}

if (!function_exists('isLocalHostName')) {
    function isLocalHostName(string $host): bool {
        $h = strtolower(trim($host));
        if ($h === '') {
            return true;
        }
        // Buang nombor port (cth: localhost:8080)
        $h = preg_replace('/:\d+$/', '', $h);
        return in_array($h, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }
}

if (!function_exists('getRequestHost')) {
    function getRequestHost(): string {
        $rawHost = trim((string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? '')));
        if (strpos($rawHost, ',') !== false) {
            $rawHost = trim(explode(',', $rawHost)[0]);
        }
        return $rawHost;
    }
}

if (!function_exists('getAppBasePath')) {
    /**
     * Kesan laluan asas aplikasi secara automatik ('' jika di root, atau '/bazar_mpm' jika dalam subfolder / Apache Alias).
     */
    function getAppBasePath(): string {
        // 1. Kesan daripada SCRIPT_NAME (paling tepat walaupun pelayan guna Apache Alias / symlink)
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptName !== '' && $scriptName[0] === '/') {
            if (preg_match('#^(.*?)/(?:admin|superadmin|peniaga|ketua_jabatan|api)/#i', $scriptName, $m)) {
                $base = rtrim($m[1], '/');
                return $base === '' ? '' : $base;
            }
            $dir = rtrim(dirname($scriptName), '/');
            if ($dir !== '' && $dir !== '.' && $dir !== '/') {
                return $dir;
            }
            if ($dir === '' || $dir === '/') {
                return '';
            }
        }

        // 2. Fallback: bandingkan DOCUMENT_ROOT dengan direktori aplikasi
        $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $appRoot = realpath(dirname(__DIR__));
        if ($docRoot !== false && $appRoot !== false) {
            $docNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
            $appNorm = rtrim(str_replace('\\', '/', $appRoot), '/');
            if (strcasecmp($docNorm, $appNorm) === 0) {
                return '';
            }
            if (stripos($appNorm, $docNorm . '/') === 0) {
                return '/' . trim(substr($appNorm, strlen($docNorm)), '/');
            }
        }

        // 3. Fallback: laluan dalam APP_URL
        $envUrl = trim((string)($_ENV['APP_URL'] ?? (getenv('APP_URL') ?: '')));
        if ($envUrl !== '') {
            $envHost = (string)(parse_url($envUrl, PHP_URL_HOST) ?? '');
            $reqHost = getRequestHost();
            if (!(isLocalHostName($envHost) && $reqHost !== '' && !isLocalHostName($reqHost))) {
                $path = parse_url($envUrl, PHP_URL_PATH);
                if (is_string($path) && $path !== '' && $path !== '/') {
                    return '/' . trim($path, '/');
                }
            }
            return '';
        }
        return '';
    }
}

if (!function_exists('getAppUrl')) {
    /**
     * Dapatkan URL penuh aplikasi daripada .env (APP_URL) atau kesan automatik daripada host & laluan asas.
     * Jika APP_URL masih menunjuk kepada localhost tetapi aplikasi diakses melalui domain pelayan sebenar,
     * host pelayan sebenar akan digunakan secara automatik.
     */
    function getAppUrl(): string {
        $envUrl = trim((string)($_ENV['APP_URL'] ?? (getenv('APP_URL') ?: '')));
        if ($envUrl !== '' && !preg_match('#^https?://#i', $envUrl)) {
            $envUrl = 'https://' . ltrim($envUrl, '/');
        }
        $reqHost = getRequestHost();
        if ($envUrl !== '') {
            $envHost = (string)(parse_url($envUrl, PHP_URL_HOST) ?? '');
            if ($envHost !== '' && !(isLocalHostName($envHost) && $reqHost !== '' && !isLocalHostName($reqHost))) {
                return rtrim($envUrl, '/');
            }
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on');
        $protocol = $isHttps ? 'https://' : 'http://';
        $host = $reqHost !== '' ? $reqHost : 'smartbazar.mpmuar.gov.my';
        if (isLocalHostName($host)) {
            return rtrim($protocol . $host . getAppBasePath(), '/');
        }
        return rtrim($protocol . $host . getAppBasePath(), '/');
    }
}

if (!function_exists('safeErrorMessage')) {
    /**
     * Log ralat teknikal ke server log dan pulangkan mesej selamat kepada pengguna.
     * Butiran teknikal hanya dipaparkan jika APP_DEBUG=true (bukan production).
     */
    function safeErrorMessage(string $publicMessage, string $internalError = ''): string {
        if ($internalError !== '') {
            error_log($publicMessage . ' | ' . $internalError);
        }
        if (isAppDebug() && $internalError !== '') {
            return $publicMessage . ' (' . $internalError . ')';
        }
        return $publicMessage;
    }
}

if (isAppDebug()) {
    @ini_set('display_errors', '1');
    @ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);

    set_exception_handler(function (Throwable $e) {
        error_log('Uncaught Exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (php_sapi_name() === 'cli') {
            fwrite(STDERR, "Ralat sistem berlaku.\n");
            exit(1);
        }
        if (!headers_sent()) {
            http_response_code(500);
        }
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isAjax = (
            (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
            stripos($accept, 'application/json') !== false ||
            strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false
        );
        if ($isAjax) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode(['status' => 'error', 'success' => false, 'message' => 'Ralat dalaman pelayan. Sila cuba sebentar lagi.']);
        } else {
            echo 'Ralat dalaman pelayan. Sila cuba sebentar lagi.';
        }
        exit;
    });
}

$db_host = $_ENV['DB_HOST'] ?? (getenv('DB_HOST') ?: 'localhost');
$db_port = $_ENV['DB_PORT'] ?? (getenv('DB_PORT') ?: '3306');
$db_name = $_ENV['DB_NAME'] ?? (getenv('DB_NAME') ?: 'bazar_mpm');
$db_user = $_ENV['DB_USER'] ?? (getenv('DB_USER') ?: 'root');
$db_pass = $_ENV['DB_PASS'] ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// MySQLi Connection (used by all existing bazar_mpm scripts)
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, (int)$db_port);
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    if (!headers_sent()) {
        http_response_code(500);
    }
    die(isAppDebug()
        ? ("Database connection failed: " . htmlspecialchars($conn->connect_error, ENT_QUOTES, 'UTF-8'))
        : "Ralat sambungan pangkalan data. Sila cuba sebentar lagi.");
}
$conn->set_charset("utf8mb4");
@$conn->query("SET time_zone = '+08:00'");

// Pastikan lajur no_kp wujud dalam jadual peniaga dan permohonan_bazar
try {
    $chkCol = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'no_kp'");
    if ($chkCol && $chkCol->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN no_kp VARCHAR(20) NULL AFTER nama");
    }
} catch (Throwable $e) {}

try {
    $chkColAlamat = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'alamat'");
    if ($chkColAlamat && $chkColAlamat->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN alamat TEXT NULL AFTER email");
    }
} catch (Throwable $e) {}

try {
    $chkColPoskod = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'poskod'");
    if ($chkColPoskod && $chkColPoskod->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN poskod VARCHAR(10) NULL AFTER alamat");
    }
} catch (Throwable $e) {}

try {
    $chkColGambarPeniaga = $conn->query("SHOW COLUMNS FROM peniaga LIKE 'gambar_pemohon'");
    if ($chkColGambarPeniaga && $chkColGambarPeniaga->num_rows === 0) {
        $conn->query("ALTER TABLE peniaga ADD COLUMN gambar_pemohon VARCHAR(255) NULL AFTER alamat");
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

// Pastikan lajur permohonan buka kemaskini selepas tarikh tutup wujud dalam permohonan_bazar
try {
    $chkColMohonKemaskini = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'status_buka_kemaskini'");
    if ($chkColMohonKemaskini && $chkColMohonKemaskini->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN mohon_buka_kemaskini TINYINT(1) DEFAULT 0");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN status_buka_kemaskini VARCHAR(50) DEFAULT 'Tiada'");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN sebab_mohon_kemaskini TEXT NULL");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN staf_mohon_kemaskini VARCHAR(100) NULL");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_mohon_kemaskini DATETIME NULL");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN diluluskan_oleh_superadmin VARCHAR(100) NULL");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_lulus_kemaskini DATETIME NULL");
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN catatan_superadmin TEXT NULL");
    }
    $chkColKunci = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'maklumat_dikunci'");
    if ($chkColKunci && $chkColKunci->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN maklumat_dikunci TEXT NULL AFTER catatan_superadmin");
    }
    $chkColTamatKemaskini = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'tarikh_tamat_kemaskini'");
    if ($chkColTamatKemaskini && $chkColTamatKemaskini->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_tamat_kemaskini DATETIME NULL AFTER tarikh_lulus_kemaskini");
    }
} catch (Throwable $e) {}

// Pastikan lajur pilihan_petak, no_undi, tarikh_no_undi, dan no_resit_pelbagai wujud dalam jadual permohonan_bazar
try {
    $chkColPetak = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'pilihan_petak'");
    if ($chkColPetak && $chkColPetak->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN pilihan_petak VARCHAR(50) NOT NULL DEFAULT '1 Petak' AFTER lokasi_bazar");
    }
} catch (Throwable $e) {}

try {
    $chkColNoUndi = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'no_undi'");
    if ($chkColNoUndi && $chkColNoUndi->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN no_undi VARCHAR(50) NULL");
    }
} catch (Throwable $e) {}

try {
    $chkColTarikhUndi = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'tarikh_no_undi'");
    if ($chkColTarikhUndi && $chkColTarikhUndi->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_no_undi DATETIME NULL");
    }
} catch (Throwable $e) {}

try {
    $chkColResit = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'no_resit_pelbagai'");
    if ($chkColResit && $chkColResit->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN no_resit_pelbagai VARCHAR(100) NULL");
    }
} catch (Throwable $e) {}

// Pastikan lajur kehadiran pengundian & senarai gantian wujud dalam permohonan_bazar
try {
    $chkColHadir = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'status_kehadiran_undi'");
    if ($chkColHadir && $chkColHadir->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN status_kehadiran_undi VARCHAR(30) NOT NULL DEFAULT 'Belum Disahkan'");
    }
    $chkColGanti = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'status_gantian'");
    if ($chkColGanti && $chkColGanti->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN status_gantian VARCHAR(30) NOT NULL DEFAULT 'Tiada'");
    }
    $chkColTarikhGanti = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'tarikh_dipilih_gantian'");
    if ($chkColTarikhGanti && $chkColTarikhGanti->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_dipilih_gantian DATETIME NULL");
    }
    // Pastikan lajur no_rujukan ikut tahun bazar wujud (cth: #MPM-2027-00001)
    $chkColRef = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'no_rujukan'");
    if ($chkColRef && $chkColRef->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN no_rujukan VARCHAR(30) NULL AFTER id");
    }
    // Pastikan lajur jualan semula petak wujud dalam permohonan_bazar
    $chkColJual = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'status_jual_semula'");
    if ($chkColJual && $chkColJual->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN status_jual_semula VARCHAR(40) NOT NULL DEFAULT 'Tersedia'");
    }
    $chkColPembeli = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'pembeli_jual_semula'");
    if ($chkColPembeli && $chkColPembeli->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN pembeli_jual_semula VARCHAR(255) NULL");
    }
    $chkColPembeliId = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'pembeli_permohonan_id'");
    if ($chkColPembeliId && $chkColPembeliId->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN pembeli_permohonan_id INT(11) NULL");
    }
    $chkColResitJual = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'no_resit_jual_semula'");
    if ($chkColResitJual && $chkColResitJual->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN no_resit_jual_semula VARCHAR(100) NULL");
    }
    $chkColTarikhJual = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'tarikh_jual_semula'");
    if ($chkColTarikhJual && $chkColTarikhJual->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_jual_semula DATETIME NULL");
    }
    // Backfill rekod lama yang belum mempunyai no_rujukan (mula 00001 bagi setiap tahun)
    $chkEmptyRef = $conn->query("SELECT id, COALESCE(NULLIF(CAST(tahun_bazar AS UNSIGNED), 0), YEAR(created_at), YEAR(CURDATE())) AS thn FROM permohonan_bazar WHERE no_rujukan IS NULL OR no_rujukan = '' ORDER BY thn ASC, created_at ASC, id ASC");
    if ($chkEmptyRef && $chkEmptyRef->num_rows > 0) {
        $maxByYear = [];
        $exRes = $conn->query("SELECT no_rujukan FROM permohonan_bazar WHERE no_rujukan IS NOT NULL AND no_rujukan != ''");
        if ($exRes) {
            while ($exRow = $exRes->fetch_assoc()) {
                if (preg_match('/^#MPM-(\d{4})-(\d+)$/', trim((string)$exRow['no_rujukan']), $mRef)) {
                    $yrKey = $mRef[1];
                    $seqVal = (int)$mRef[2];
                    if (!isset($maxByYear[$yrKey]) || $seqVal > $maxByYear[$yrKey]) {
                        $maxByYear[$yrKey] = $seqVal;
                    }
                }
            }
        }
        $updRefStmt = $conn->prepare("UPDATE permohonan_bazar SET no_rujukan = ? WHERE id = ?");
        if ($updRefStmt) {
            while ($eRow = $chkEmptyRef->fetch_assoc()) {
                $yrStr = preg_replace('/[^0-9]/', '', (string)($eRow['thn'] ?? ''));
                if (strlen($yrStr) !== 4) {
                    $yrStr = date('Y');
                }
                $nextSeq = ($maxByYear[$yrStr] ?? 0) + 1;
                $maxByYear[$yrStr] = $nextSeq;
                $genRef = '#MPM-' . $yrStr . '-' . str_pad((string)$nextSeq, 5, '0', STR_PAD_LEFT);
                $rowIdRef = (int)$eRow['id'];
                $updRefStmt->bind_param("si", $genRef, $rowIdRef);
                $updRefStmt->execute();
            }
            $updRefStmt->close();
        }
    }
} catch (Throwable $e) {}

// Pastikan lajur kuota pecahan petak wujud dalam jadual petak_tahunan
try {
    $chkColK1 = $conn->query("SHOW COLUMNS FROM petak_tahunan LIKE 'kuota_1petak'");
    if ($chkColK1 && $chkColK1->num_rows === 0) {
        $conn->query("ALTER TABLE petak_tahunan ADD COLUMN kuota_1petak INT UNSIGNED NOT NULL DEFAULT 0 AFTER jumlah_petak");
    }
    $chkColK2 = $conn->query("SHOW COLUMNS FROM petak_tahunan LIKE 'kuota_2petak'");
    if ($chkColK2 && $chkColK2->num_rows === 0) {
        $conn->query("ALTER TABLE petak_tahunan ADD COLUMN kuota_2petak INT UNSIGNED NOT NULL DEFAULT 0 AFTER kuota_1petak");
    }
    $chkColKb = $conn->query("SHOW COLUMNS FROM petak_tahunan LIKE 'kuota_berbakar'");
    if ($chkColKb && $chkColKb->num_rows === 0) {
        $conn->query("ALTER TABLE petak_tahunan ADD COLUMN kuota_berbakar INT UNSIGNED NOT NULL DEFAULT 0 AFTER kuota_2petak");
    }
} catch (Throwable $e) {}

/**
 * Dapatkan rekod tetapan tarikh mula & tutup permohonan bazar ramadan
 */
function getTetapanPermohonanBazar($tahun = null) {
    global $conn;
    $res = null;
    if ($tahun && is_numeric($tahun)) {
        $stmt = $conn->prepare("SELECT * FROM tetapan_permohonan WHERE tahun = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $tahun);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && $r->num_rows > 0) {
                $res = $r->fetch_assoc();
            }
            $stmt->close();
        }
    }
    if (!$res) {
        $q = $conn->query("SELECT * FROM tetapan_permohonan ORDER BY tahun DESC LIMIT 1");
        if ($q && $q->num_rows > 0) {
            $res = $q->fetch_assoc();
        }
    }
    if (!$res) {
        $q = $conn->query("SELECT * FROM maklumat ORDER BY id DESC LIMIT 1");
        if ($q && $q->num_rows > 0) {
            $m = $q->fetch_assoc();
            $res = [
                'tahun' => date('Y', strtotime($m['tarikh_mula'] ?? 'now')),
                'tarikh_mula' => $m['tarikh_mula'] ?? date('Y-m-d'),
                'masa_mula' => $m['masa_mula'] ?? '08:00:00',
                'tarikh_tutup' => $m['tarikh_tutup'] ?? date('Y-m-d'),
                'masa_tutup' => $m['masa_tutup'] ?? '17:00:00',
                'status' => $m['status'] ?? 'Aktif'
            ];
        }
    }
    return $res;
}

/**
 * Semak sama ada tarikh tutup permohonan telah tamat
 */
function isTarikhTutupPermohonan($tahun = null) {
    $t = getTetapanPermohonanBazar($tahun);
    if (!$t) return false;
    if (($t['status'] ?? 'Aktif') !== 'Aktif') {
        return true;
    }
    $tutupStr = ($t['tarikh_tutup'] ?? date('Y-m-d')) . ' ' . ($t['masa_tutup'] ?? '23:59:59');
    try {
        $dtTutup = new DateTime($tutupStr);
        $dtNow = new DateTime();
        return ($dtNow > $dtTutup);
    } catch (Throwable $e) {
        return false;
    }
}

try {
    $chkColGambarStaf = $conn->query("SHOW COLUMNS FROM pengguna LIKE 'gambar'");
    if ($chkColGambarStaf && $chkColGambarStaf->num_rows === 0) {
        $conn->query("ALTER TABLE pengguna ADD COLUMN gambar VARCHAR(255) NULL AFTER kata_laluan");
    }
} catch (Throwable $e) {}

// Pastikan peranan pengguna menyokong 'Staf', 'Ketua Jabatan', 'Super Admin'
try {
    $chkPeranan = $conn->query("SHOW COLUMNS FROM pengguna LIKE 'peranan'");
    if ($chkPeranan && $pCol = $chkPeranan->fetch_assoc()) {
        $colType = (string)($pCol['Type'] ?? '');
        if (strpos($colType, "'Ketua Jabatan'") === false || strpos($colType, "'Staf'") === false || strpos($colType, "'Admin'") !== false) {
            $conn->query("ALTER TABLE pengguna MODIFY COLUMN peranan ENUM('Admin','Staf','Ketua Jabatan','Super Admin') NOT NULL DEFAULT 'Staf'");
            $conn->query("UPDATE pengguna SET peranan = 'Staf' WHERE peranan = 'Admin'");
            $conn->query("ALTER TABLE pengguna MODIFY COLUMN peranan ENUM('Staf','Ketua Jabatan','Super Admin') NOT NULL DEFAULT 'Staf'");
        }
    }
} catch (Throwable $e) {}

// Pastikan status 'Disemak' wujud, tiada lagi status 'Kemaskini' lama, dan lajur kelulusan Ketua Jabatan wujud dalam permohonan_bazar
try {
    $chkStatusCol = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'status'");
    if ($chkStatusCol && $sCol = $chkStatusCol->fetch_assoc()) {
        $sType = (string)($sCol['Type'] ?? '');
        if (strpos($sType, "'Disemak'") === false || strpos($sType, "'Kemaskini'") !== false) {
            if (strpos($sType, "'Disemak'") === false) {
                $conn->query("ALTER TABLE permohonan_bazar MODIFY COLUMN status ENUM('Menunggu Semakan','Disemak','Perlu Kemaskini','Kemaskini','Diluluskan','Ditolak') NOT NULL DEFAULT 'Menunggu Semakan'");
            }
            $conn->query("UPDATE permohonan_bazar SET status = 'Menunggu Semakan' WHERE status = 'Kemaskini'");
            $conn->query("ALTER TABLE permohonan_bazar MODIFY COLUMN status ENUM('Menunggu Semakan','Disemak','Perlu Kemaskini','Diluluskan','Ditolak') NOT NULL DEFAULT 'Menunggu Semakan'");
        }
    }
    $chkDiluluskan = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'diluluskan_oleh'");
    if ($chkDiluluskan && $chkDiluluskan->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN diluluskan_oleh VARCHAR(100) NULL AFTER disemak_oleh");
    }
    $chkTarikhLulus = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'tarikh_diluluskan'");
    if ($chkTarikhLulus && $chkTarikhLulus->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN tarikh_diluluskan DATETIME NULL AFTER diluluskan_oleh");
    }
} catch (Throwable $e) {}

// Pastikan jadual tetapan_pengundian wujud bagi mengurus tarikh pengundian petak bazar
try {
    $conn->query("
        CREATE TABLE IF NOT EXISTS `tetapan_pengundian` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `tahun` YEAR(4) NOT NULL,
            `lokasi_bazar` VARCHAR(255) NOT NULL DEFAULT 'Semua Lokasi',
            `tarikh_undi` DATE NOT NULL,
            `masa_mula` TIME NOT NULL DEFAULT '09:00:00',
            `masa_tamat` TIME NULL DEFAULT '13:00:00',
            `tempat_undi` VARCHAR(255) NOT NULL,
            `catatan` TEXT NULL,
            `jumlah_emel_dihantar` INT NOT NULL DEFAULT 0,
            `ditetapkan_oleh` VARCHAR(100) NULL,
            `tarikh_ditetapkan` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `tarikh_kemaskini` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY (`tahun`),
            KEY (`lokasi_bazar`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    $chkColUndi = $conn->query("SHOW COLUMNS FROM permohonan_bazar LIKE 'emel_pengundian_dihantar'");
    if ($chkColUndi && $chkColUndi->num_rows === 0) {
        $conn->query("ALTER TABLE permohonan_bazar ADD COLUMN emel_pengundian_dihantar TINYINT(1) DEFAULT 0");
    }

    // Pastikan jadual password_resets wujud bagi tetapan semula kata laluan
    $conn->query("
        CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(255) NOT NULL,
            `token` VARCHAR(255) NOT NULL,
            `role` VARCHAR(50) DEFAULT 'peniaga',
            `used` TINYINT(1) DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `expires_at` DATETIME NOT NULL,
            KEY (`email`),
            KEY (`token`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Pastikan jadual notifikasi_peniaga wujud bagi notifikasi dalam sistem peniaga
    $conn->query("
        CREATE TABLE IF NOT EXISTS `notifikasi_peniaga` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `peniaga_id` INT NULL,
            `email` VARCHAR(255) NOT NULL DEFAULT '',
            `username` VARCHAR(100) NULL,
            `permohonan_id` INT NULL,
            `no_rujukan` VARCHAR(100) NULL,
            `jenis` VARCHAR(60) NOT NULL DEFAULT 'Umum',
            `tajuk` VARCHAR(255) NOT NULL,
            `ringkasan` TEXT NULL,
            `kandungan_html` LONGTEXT NULL,
            `pautan` VARCHAR(255) NULL,
            `emel_dihantar` TINYINT(1) NOT NULL DEFAULT 0,
            `dibaca` TINYINT(1) NOT NULL DEFAULT 0,
            `tarikh_dibaca` DATETIME NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_peniaga_id` (`peniaga_id`),
            KEY `idx_email` (`email`),
            KEY `idx_username` (`username`),
            KEY `idx_dibaca` (`dibaca`),
            KEY `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Throwable $e) {}

if (!function_exists('createPeniagaNotification')) {
    /**
     * Simpan notifikasi dalam sistem untuk peniaga (dipautkan secara automatik apabila e-mel auto-generate dijana).
     */
    function createPeniagaNotification($conn, array $data): int {
        if (!($conn instanceof mysqli)) {
            return 0;
        }
        try {
            $email = trim((string)($data['email'] ?? ''));
            $username = trim((string)($data['username'] ?? ''));
            $peniagaId = isset($data['peniaga_id']) && (int)$data['peniaga_id'] > 0 ? (int)$data['peniaga_id'] : null;
            $noKp = trim((string)($data['no_kp'] ?? ''));
            $permohonanId = isset($data['permohonan_id']) && (int)$data['permohonan_id'] > 0 ? (int)$data['permohonan_id'] : null;
            $noRujukan = trim((string)($data['no_rujukan'] ?? ''));
            $jenis = trim((string)($data['jenis'] ?? 'Umum'));
            $tajuk = trim((string)($data['tajuk'] ?? 'Notifikasi Sistem SMART BAZAR@MUAR'));
            $ringkasan = trim((string)($data['ringkasan'] ?? ''));
            $kandunganHtml = (string)($data['kandungan_html'] ?? '');
            $pautan = trim((string)($data['pautan'] ?? ''));
            $emelDihantar = !empty($data['emel_dihantar']) ? 1 : 0;

            if (mb_strlen($tajuk) > 255) {
                $tajuk = mb_substr($tajuk, 0, 252) . '...';
            }

            // Cuba padankan peniaga_id / username / email daripada jadual peniaga
            if ($peniagaId === null || $username === '' || $email === '') {
                $cleanNoKp = preg_replace('/\D/', '', $noKp);
                $stmtP = $conn->prepare("
                    SELECT id_peniaga, username, email
                    FROM peniaga
                    WHERE (? != '' AND email = ?)
                       OR (? != '' AND username = ?)
                       OR (? != '' AND REPLACE(REPLACE(COALESCE(no_kp, ''), '-', ''), ' ', '') = ?)
                    LIMIT 1
                ");
                if ($stmtP) {
                    $stmtP->bind_param("ssssss", $email, $email, $username, $username, $cleanNoKp, $cleanNoKp);
                    $stmtP->execute();
                    $resP = $stmtP->get_result();
                    if ($resP && $rowP = $resP->fetch_assoc()) {
                        if ($peniagaId === null && !empty($rowP['id_peniaga'])) {
                            $peniagaId = (int)$rowP['id_peniaga'];
                        }
                        if ($username === '' && !empty($rowP['username'])) {
                            $username = (string)$rowP['username'];
                        }
                        if ($email === '' && !empty($rowP['email'])) {
                            $email = (string)$rowP['email'];
                        }
                    }
                    $stmtP->close();
                }
            }

            if ($peniagaId === null && $email === '' && $username === '') {
                return 0;
            }

            $stmt = $conn->prepare("
                INSERT INTO notifikasi_peniaga
                    (peniaga_id, email, username, permohonan_id, no_rujukan, jenis, tajuk, ringkasan, kandungan_html, pautan, emel_dihantar)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                return 0;
            }

            $uVal = $username !== '' ? $username : null;
            $refVal = $noRujukan !== '' ? $noRujukan : null;
            $ringVal = $ringkasan !== '' ? $ringkasan : null;
            $htmlVal = $kandunganHtml !== '' ? $kandunganHtml : null;
            $linkVal = $pautan !== '' ? $pautan : null;

            $stmt->bind_param(
                "ississssssi",
                $peniagaId,
                $email,
                $uVal,
                $permohonanId,
                $refVal,
                $jenis,
                $tajuk,
                $ringVal,
                $htmlVal,
                $linkVal,
                $emelDihantar
            );
            $stmt->execute();
            $insertId = (int)$stmt->insert_id;
            $stmt->close();
            return $insertId;
        } catch (Throwable $e) {
            error_log('createPeniagaNotification Error: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getPeniagaUnreadNotificationCount')) {
    function getPeniagaUnreadNotificationCount($conn, int $peniagaId = 0, string $email = '', string $username = ''): int {
        if (!($conn instanceof mysqli)) {
            return 0;
        }
        $email = trim($email);
        $username = trim($username);
        if ($peniagaId <= 0 && $email === '' && $username === '') {
            return 0;
        }
        try {
            $stmt = $conn->prepare("
                SELECT COUNT(*) AS cnt
                FROM notifikasi_peniaga
                WHERE dibaca = 0
                  AND (
                      (? > 0 AND peniaga_id = ?)
                      OR (? != '' AND email = ?)
                      OR (? != '' AND username = ?)
                  )
            ");
            if (!$stmt) return 0;
            $stmt->bind_param("iissss", $peniagaId, $peniagaId, $email, $email, $username, $username);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return (int)($row['cnt'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('getPeniagaNotifications')) {
    function getPeniagaNotifications($conn, int $peniagaId = 0, string $email = '', string $username = '', int $limit = 20, int $offset = 0, bool $onlyUnread = false): array {
        if (!($conn instanceof mysqli)) {
            return [];
        }
        $email = trim($email);
        $username = trim($username);
        if ($peniagaId <= 0 && $email === '' && $username === '') {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        try {
            $unreadClause = $onlyUnread ? "AND dibaca = 0" : "";
            $sql = "
                SELECT id, peniaga_id, email, username, permohonan_id, no_rujukan, jenis, tajuk, ringkasan, kandungan_html, pautan, emel_dihantar, dibaca, tarikh_dibaca, created_at
                FROM notifikasi_peniaga
                WHERE (
                    (? > 0 AND peniaga_id = ?)
                    OR (? != '' AND email = ?)
                    OR (? != '' AND username = ?)
                )
                {$unreadClause}
                ORDER BY created_at DESC, id DESC
                LIMIT ? OFFSET ?
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("iissssii", $peniagaId, $peniagaId, $email, $email, $username, $username, $limit, $offset);
            $stmt->execute();
            $res = $stmt->get_result();
            $items = [];
            while ($row = $res->fetch_assoc()) {
                $items[] = $row;
            }
            $stmt->close();
            return $items;
        } catch (Throwable $e) {
            return [];
        }
    }
}

// Inisialisasi jadual keselamatan (login_attempts & audit_log)
initSecurityTables($conn);

// Pastikan ejaan pilihan petak berbakar diseragamkan kepada 'Berbakar (1 Petak)'
try {
    $conn->query("UPDATE permohonan_bazar SET pilihan_petak = 'Berbakar (1 Petak)' WHERE pilihan_petak IN ('Berbakar', 'Petak Berbakar')");
} catch (Throwable $e) {}

// Pastikan sebarang ejaan Ramadhan ditukar kepada Ramadan
try {
    $conn->query("UPDATE maklumat SET tajuk = REPLACE(tajuk, 'Ramadhan', 'Ramadan'), keterangan = REPLACE(keterangan, 'Ramadhan', 'Ramadan') WHERE tajuk LIKE '%Ramadhan%' OR keterangan LIKE '%Ramadhan%'");
    $conn->query("UPDATE tetapan_permohonan SET catatan = REPLACE(catatan, 'Ramadhan', 'Ramadan') WHERE catatan LIKE '%Ramadhan%'");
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

if (!function_exists('normalizePetakTypeKey')) {
    function normalizePetakTypeKey($pilihanPetak): string {
        $val = strtolower(trim((string)$pilihanPetak));
        if (strpos($val, 'berbakar') !== false) {
            return 'berbakar';
        }
        if (strpos($val, '2') !== false) {
            return '2petak';
        }
        return '1petak';
    }
}

if (!function_exists('getPetakTypeLabel')) {
    function getPetakTypeLabel(string $typeKey): string {
        switch ($typeKey) {
            case '2petak':
                return '2 Petak';
            case 'berbakar':
                return 'Berbakar (1 Petak)';
            default:
                return '1 Petak';
        }
    }
}

if (!function_exists('isApplicationPeriodClosed')) {
    /**
     * Semak sama ada tempoh permohonan bagi tahun tertentu telah ditutup
     * berdasarkan jadual tetapan_permohonan.
     */
    function isApplicationPeriodClosed($conn, $tahun): bool {
        $thn = trim((string)$tahun);
        if ($thn === '' || !($conn instanceof mysqli)) {
            return false;
        }
        $stmt = $conn->prepare("
            SELECT tarikh_tutup, masa_tutup, status
            FROM tetapan_permohonan
            WHERE tahun = ?
            ORDER BY id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("s", $thn);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return false;
        }
        if (($row['status'] ?? '') === 'Tidak Aktif') {
            return true;
        }
        $tarikhTutup = trim((string)($row['tarikh_tutup'] ?? ''));
        $masaTutup = trim((string)($row['masa_tutup'] ?? '23:59:59'));
        if ($tarikhTutup === '') {
            return false;
        }
        $tutupTs = strtotime($tarikhTutup . ' ' . ($masaTutup !== '' ? $masaTutup : '23:59:59'));
        if ($tutupTs === false) {
            return false;
        }
        return time() > $tutupTs;
    }
}

if (!function_exists('getQuotaEligibilityData')) {
    /**
     * Kira kelayakan tapak bagi setiap permohonan mengikut pecahan kuota jenis petak
     * (1 Petak, 2 Petak, Berbakar (1 Petak)) setiap lokasi & tahun berdasarkan susunan
     * masa penghantaran (created_at ASC, id ASC).
     * Had senarai simpanan bagi setiap jenis petak ialah 10% (dibundar ke bawah / floor)
     * daripada jumlah kuota jenis petak tersebut di lokasi berkenaan.
     */
    function getQuotaEligibilityData($conn, $tahun = '') {
        $result = [
            'by_id' => [],
            'location_quotas' => [],
            'location_quotas_by_name' => [],
            'location_summary' => [],
            'location_summary_by_name' => []
        ];

        $baseQuotas = [];
        $nameToId = [];
        $lRes = $conn->query("SELECT id, nama_lokasi, bil_petak_mpm FROM lokasi_bazar");
        if ($lRes) {
            while ($l = $lRes->fetch_assoc()) {
                $lid = (int)$l['id'];
                $nama = trim((string)($l['nama_lokasi'] ?? ''));
                $baseQuotas[$lid] = [
                    'nama_lokasi' => $nama,
                    'bil_petak_mpm' => max(0, (int)($l['bil_petak_mpm'] ?? 0))
                ];
                if ($nama !== '') {
                    $nameToId[strtolower($nama)] = $lid;
                }
            }
        }

        $yearlyQuotas = [];
        $ptStmt = null;
        if ($tahun !== '' && $tahun !== null) {
            $ptStmt = $conn->prepare("
                SELECT lokasi_id, tahun, jumlah_petak,
                       COALESCE(kuota_1petak, 0) AS kuota_1petak,
                       COALESCE(kuota_2petak, 0) AS kuota_2petak,
                       COALESCE(kuota_berbakar, 0) AS kuota_berbakar
                FROM petak_tahunan
                WHERE tahun = ?
            ");
            if ($ptStmt) {
                $tStr = (string)$tahun;
                $ptStmt->bind_param("s", $tStr);
                $ptStmt->execute();
                $ptRes = $ptStmt->get_result();
            } else {
                $ptRes = false;
            }
        } else {
            $ptRes = $conn->query("
                SELECT lokasi_id, tahun, jumlah_petak,
                       COALESCE(kuota_1petak, 0) AS kuota_1petak,
                       COALESCE(kuota_2petak, 0) AS kuota_2petak,
                       COALESCE(kuota_berbakar, 0) AS kuota_berbakar
                FROM petak_tahunan
            ");
        }
        if ($ptRes) {
            while ($pt = $ptRes->fetch_assoc()) {
                $key = (string)$pt['tahun'] . '|' . (int)$pt['lokasi_id'];
                $k1 = max(0, (int)($pt['kuota_1petak'] ?? 0));
                $k2 = max(0, (int)($pt['kuota_2petak'] ?? 0));
                $kb = max(0, (int)($pt['kuota_berbakar'] ?? 0));
                $jp = max(0, (int)($pt['jumlah_petak'] ?? 0));
                if ($jp <= 0 && ($k1 > 0 || $k2 > 0 || $kb > 0)) {
                    $jp = $k1 + ($k2 * 2) + $kb;
                }
                $yearlyQuotas[$key] = [
                    'jumlah_petak' => $jp,
                    'kuota_1petak' => $k1,
                    'kuota_2petak' => $k2,
                    'kuota_berbakar' => $kb,
                    'has_type_quotas' => ($k1 > 0 || $k2 > 0 || $kb > 0)
                ];
            }
        }
        if ($ptStmt) {
            $ptStmt->close();
        }

        $getQuotaConfig = function($thn, $lid) use ($yearlyQuotas, $baseQuotas) {
            $key = (string)$thn . '|' . (int)$lid;
            if (isset($yearlyQuotas[$key])) {
                $cfg = $yearlyQuotas[$key];
                if ($cfg['jumlah_petak'] > 0 || $cfg['has_type_quotas']) {
                    return $cfg;
                }
            }
            $fallbackTotal = $baseQuotas[(int)$lid]['bil_petak_mpm'] ?? 0;
            return [
                'jumlah_petak' => $fallbackTotal,
                'kuota_1petak' => 0,
                'kuota_2petak' => 0,
                'kuota_berbakar' => 0,
                'has_type_quotas' => false
            ];
        };

        $buildInitByType = function(array $qCfg) {
            $k1 = (int)$qCfg['kuota_1petak'];
            $k2 = (int)$qCfg['kuota_2petak'];
            $kb = (int)$qCfg['kuota_berbakar'];
            $s1 = (int)floor($k1 * 0.10);
            $s2 = (int)floor($k2 * 0.10);
            $sb = (int)floor($kb * 0.10);
            return [
                '1petak' => [
                    'label' => '1 Petak',
                    'kuota' => $k1,
                    'used' => 0,
                    'simpanan_limit' => $s1,
                    'simpanan_count' => 0,
                    'overflow_count' => 0,
                    'total_limit' => $k1 + $s1,
                    'total_used' => 0,
                    'is_full' => ($k1 + $s1) <= 0
                ],
                '2petak' => [
                    'label' => '2 Petak',
                    'kuota' => $k2,
                    'used' => 0,
                    'simpanan_limit' => $s2,
                    'simpanan_count' => 0,
                    'overflow_count' => 0,
                    'total_limit' => $k2 + $s2,
                    'total_used' => 0,
                    'is_full' => ($k2 + $s2) <= 0
                ],
                'berbakar' => [
                    'label' => 'Berbakar (1 Petak)',
                    'kuota' => $kb,
                    'used' => 0,
                    'simpanan_limit' => $sb,
                    'simpanan_count' => 0,
                    'overflow_count' => 0,
                    'total_limit' => $kb + $sb,
                    'total_used' => 0,
                    'is_full' => ($kb + $sb) <= 0
                ]
            ];
        };

        if ($tahun !== '' && $tahun !== null) {
            foreach ($baseQuotas as $lid => $info) {
                $qCfg = $getQuotaConfig($tahun, $lid);
                $q = (int)$qCfg['jumlah_petak'];
                $byTypeInit = $buildInitByType($qCfg);
                $simTotalLimit = $qCfg['has_type_quotas']
                    ? ($byTypeInit['1petak']['simpanan_limit'] + $byTypeInit['2petak']['simpanan_limit'] + $byTypeInit['berbakar']['simpanan_limit'])
                    : (int)floor($q * 0.10);
                $result['location_quotas'][$lid] = $q;
                $initSum = [
                    'lokasi_id' => $lid,
                    'nama_lokasi' => $info['nama_lokasi'],
                    'kuota' => $q,
                    'has_type_quotas' => $qCfg['has_type_quotas'],
                    'by_type' => $byTypeInit,
                    'simpanan_limit_total' => $simTotalLimit,
                    'orig_petak' => 0,
                    'active_petak' => 0,
                    'layak_count' => 0,
                    'tidak_hadir_count' => 0,
                    'tidak_hadir_petak' => 0,
                    'gantian_aktif_count' => 0,
                    'gantian_aktif_petak' => 0,
                    'simpanan_count' => 0,
                    'melebihi_simpanan_count' => 0,
                    'slot_gantian_tersedia' => 0
                ];
                $result['location_summary'][$lid] = $initSum;
                if ($info['nama_lokasi'] !== '') {
                    $result['location_quotas_by_name'][strtolower($info['nama_lokasi'])] = $q;
                    $result['location_summary_by_name'][strtolower($info['nama_lokasi'])] = $initSum;
                }
            }
        }

        $appStmt = null;
        if ($tahun !== '' && $tahun !== null) {
            $appStmt = $conn->prepare("
                SELECT id, lokasi_id, lokasi_bazar, tahun_bazar, pilihan_petak, status,
                       status_kehadiran_undi, status_gantian, tarikh_dipilih_gantian
                FROM permohonan_bazar
                WHERE tahun_bazar = ?
                ORDER BY created_at ASC, id ASC
            ");
            if ($appStmt) {
                $tStr = (string)$tahun;
                $appStmt->bind_param("s", $tStr);
                $appStmt->execute();
                $appRes = $appStmt->get_result();
            } else {
                $appRes = false;
            }
        } else {
            $appRes = $conn->query("
                SELECT id, lokasi_id, lokasi_bazar, tahun_bazar, pilihan_petak, status,
                       status_kehadiran_undi, status_gantian, tarikh_dipilih_gantian
                FROM permohonan_bazar
                ORDER BY created_at ASC, id ASC
            ");
        }

        $usedPerGroup = [];
        if ($appRes) {
            while ($row = $appRes->fetch_assoc()) {
                $appId = (int)$row['id'];
                $lid = (int)($row['lokasi_id'] ?? 0);
                if ($lid <= 0 && !empty($row['lokasi_bazar'])) {
                    $lid = $nameToId[strtolower(trim((string)$row['lokasi_bazar']))] ?? 0;
                }
                $thn = (string)($row['tahun_bazar'] ?? $tahun);
                $gKey = $thn . '|' . $lid;
                $qCfg = $getQuotaConfig($thn, $lid);
                $kuota = (int)$qCfg['jumlah_petak'];
                $hasTypeQuotas = !empty($qCfg['has_type_quotas']);

                if (!isset($usedPerGroup[$gKey])) {
                    $byTypeInit = $buildInitByType($qCfg);
                    $simTotalLimit = $hasTypeQuotas
                        ? ($byTypeInit['1petak']['simpanan_limit'] + $byTypeInit['2petak']['simpanan_limit'] + $byTypeInit['berbakar']['simpanan_limit'])
                        : (int)floor($kuota * 0.10);
                    $usedPerGroup[$gKey] = [
                        'lokasi_id' => $lid,
                        'nama_lokasi' => $baseQuotas[$lid]['nama_lokasi'] ?? trim((string)($row['lokasi_bazar'] ?? '')),
                        'kuota' => $kuota,
                        'has_type_quotas' => $hasTypeQuotas,
                        'by_type' => $byTypeInit,
                        'simpanan_limit_total' => $simTotalLimit,
                        'orig_petak' => 0,
                        'active_petak' => 0,
                        'rank' => 0,
                        'layak_count' => 0,
                        'tidak_hadir_count' => 0,
                        'tidak_hadir_petak' => 0,
                        'gantian_aktif_count' => 0,
                        'gantian_aktif_petak' => 0,
                        'simpanan_count' => 0,
                        'melebihi_simpanan_count' => 0
                    ];
                }

                $status = trim((string)($row['status'] ?? ''));
                $pilihan = trim((string)($row['pilihan_petak'] ?? '1 Petak'));
                $typeKey = normalizePetakTypeKey($pilihan);
                $typeLabel = getPetakTypeLabel($typeKey);
                $petakNeed = ($typeKey === '2petak') ? 2 : 1;
                $kehadiran = trim((string)($row['status_kehadiran_undi'] ?? 'Belum Disahkan'));
                $gantian = trim((string)($row['status_gantian'] ?? 'Tiada'));

                $typeQuota = $hasTypeQuotas ? (int)$usedPerGroup[$gKey]['by_type'][$typeKey]['kuota'] : $kuota;
                $typeSimLimit = $hasTypeQuotas ? (int)$usedPerGroup[$gKey]['by_type'][$typeKey]['simpanan_limit'] : (int)$usedPerGroup[$gKey]['simpanan_limit_total'];

                if ($status === 'Diluluskan') {
                    $usedPerGroup[$gKey]['rank']++;
                    $curRank = $usedPerGroup[$gKey]['rank'];

                    // Semak kedudukan dalam kuota asal (ikut pecahan jenis petak jika ditetapkan)
                    $withinMainQuota = $hasTypeQuotas
                        ? ($typeQuota > 0 && $usedPerGroup[$gKey]['by_type'][$typeKey]['used'] < $typeQuota)
                        : ($kuota > 0 && ($usedPerGroup[$gKey]['orig_petak'] + $petakNeed) <= $kuota);

                    if ($withinMainQuota) {
                        $usedPerGroup[$gKey]['orig_petak'] += $petakNeed;
                        $usedPerGroup[$gKey]['by_type'][$typeKey]['used']++;
                        $usedPerGroup[$gKey]['by_type'][$typeKey]['total_used']++;
                        $typeUsedNow = $usedPerGroup[$gKey]['by_type'][$typeKey]['used'];

                        if ($kehadiran === 'Tidak Hadir') {
                            $usedPerGroup[$gKey]['tidak_hadir_count']++;
                            $usedPerGroup[$gKey]['tidak_hadir_petak'] += $petakNeed;
                            $result['by_id'][$appId] = [
                                'is_layak' => false,
                                'is_tidak_hadir' => true,
                                'is_simpanan' => false,
                                'is_melebihi_simpanan' => false,
                                'is_gantian' => false,
                                'in_original_quota' => true,
                                'simpanan_rank' => null,
                                'simpanan_limit' => $typeSimLimit,
                                'petak_type' => $typeKey,
                                'petak_type_label' => $typeLabel,
                                'type_kuota' => $typeQuota,
                                'type_used' => $typeUsedNow,
                                'label' => 'Tidak Layak',
                                'sebab' => 'Tidak hadir sesi pengundian',
                                'rank' => $curRank,
                                'kuota' => $kuota,
                                'lokasi_id' => $lid,
                                'petak_need' => $petakNeed,
                                'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                            ];
                        } else {
                            $usedPerGroup[$gKey]['active_petak'] += $petakNeed;
                            $usedPerGroup[$gKey]['layak_count']++;
                            $sebabLayak = $hasTypeQuotas
                                ? 'Dalam kuota ' . $typeLabel . ' (' . $typeUsedNow . '/' . $typeQuota . ')'
                                : 'Dalam kuota (' . $usedPerGroup[$gKey]['active_petak'] . '/' . $kuota . ' petak)';
                            $result['by_id'][$appId] = [
                                'is_layak' => true,
                                'is_tidak_hadir' => false,
                                'is_simpanan' => false,
                                'is_melebihi_simpanan' => false,
                                'is_gantian' => false,
                                'in_original_quota' => true,
                                'simpanan_rank' => null,
                                'simpanan_limit' => $typeSimLimit,
                                'petak_type' => $typeKey,
                                'petak_type_label' => $typeLabel,
                                'type_kuota' => $typeQuota,
                                'type_used' => $typeUsedNow,
                                'label' => 'Layak',
                                'sebab' => $sebabLayak,
                                'rank' => $curRank,
                                'kuota' => $kuota,
                                'lokasi_id' => $lid,
                                'petak_need' => $petakNeed,
                                'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                            ];
                        }
                    } else {
                        // Di luar kuota asal -> Gantian / Senarai Simpanan (had 10% floor) / Melebihi Had Simpanan
                        if ($gantian === 'Dipilih Gantian') {
                            if ($kehadiran === 'Tidak Hadir') {
                                $usedPerGroup[$gKey]['tidak_hadir_count']++;
                                $result['by_id'][$appId] = [
                                    'is_layak' => false,
                                    'is_tidak_hadir' => true,
                                    'is_simpanan' => false,
                                    'is_melebihi_simpanan' => false,
                                    'is_gantian' => true,
                                    'in_original_quota' => false,
                                    'simpanan_rank' => null,
                                    'simpanan_limit' => $typeSimLimit,
                                    'petak_type' => $typeKey,
                                    'petak_type_label' => $typeLabel,
                                    'type_kuota' => $typeQuota,
                                    'type_used' => $usedPerGroup[$gKey]['by_type'][$typeKey]['used'],
                                    'label' => 'Tidak Layak',
                                    'sebab' => 'Tidak hadir sesi pengundian (Gantian)',
                                    'rank' => $curRank,
                                    'kuota' => $kuota,
                                    'lokasi_id' => $lid,
                                    'petak_need' => $petakNeed,
                                    'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                                ];
                            } else {
                                $usedPerGroup[$gKey]['active_petak'] += $petakNeed;
                                $usedPerGroup[$gKey]['layak_count']++;
                                $usedPerGroup[$gKey]['gantian_aktif_count']++;
                                $usedPerGroup[$gKey]['gantian_aktif_petak'] += $petakNeed;
                                $result['by_id'][$appId] = [
                                    'is_layak' => true,
                                    'is_tidak_hadir' => false,
                                    'is_simpanan' => false,
                                    'is_melebihi_simpanan' => false,
                                    'is_gantian' => true,
                                    'in_original_quota' => false,
                                    'simpanan_rank' => null,
                                    'simpanan_limit' => $typeSimLimit,
                                    'petak_type' => $typeKey,
                                    'petak_type_label' => $typeLabel,
                                    'type_kuota' => $typeQuota,
                                    'type_used' => $usedPerGroup[$gKey]['by_type'][$typeKey]['used'],
                                    'label' => 'Layak (Gantian)',
                                    'sebab' => 'Dipilih daripada senarai simpanan',
                                    'rank' => $curRank,
                                    'kuota' => $kuota,
                                    'lokasi_id' => $lid,
                                    'petak_need' => $petakNeed,
                                    'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                                ];
                            }
                        } else {
                            // Semak had 10% (floor) Senarai Simpanan bagi jenis petak ini
                            $curTypeSimCount = $hasTypeQuotas
                                ? (int)$usedPerGroup[$gKey]['by_type'][$typeKey]['simpanan_count']
                                : (int)$usedPerGroup[$gKey]['simpanan_count'];

                            if ($typeSimLimit > 0 && $curTypeSimCount < $typeSimLimit) {
                                $usedPerGroup[$gKey]['simpanan_count']++;
                                $usedPerGroup[$gKey]['by_type'][$typeKey]['simpanan_count']++;
                                $usedPerGroup[$gKey]['by_type'][$typeKey]['total_used']++;
                                $sRankType = $usedPerGroup[$gKey]['by_type'][$typeKey]['simpanan_count'];
                                $sRankDisplay = $hasTypeQuotas ? $sRankType : $usedPerGroup[$gKey]['simpanan_count'];

                                $sebabSim = $hasTypeQuotas
                                    ? 'Senarai simpanan ' . $typeLabel . ' (#' . $sRankType . '/' . $typeSimLimit . ') • Melebihi kuota (' . $typeQuota . ')'
                                    : 'Senarai simpanan (#' . $sRankDisplay . '/' . $typeSimLimit . ') • Melebihi kuota (' . $kuota . ' petak)';

                                $result['by_id'][$appId] = [
                                    'is_layak' => false,
                                    'is_tidak_hadir' => false,
                                    'is_simpanan' => true,
                                    'is_melebihi_simpanan' => false,
                                    'is_gantian' => false,
                                    'in_original_quota' => false,
                                    'simpanan_rank' => $sRankDisplay,
                                    'simpanan_limit' => $typeSimLimit,
                                    'petak_type' => $typeKey,
                                    'petak_type_label' => $typeLabel,
                                    'type_kuota' => $typeQuota,
                                    'type_used' => $usedPerGroup[$gKey]['by_type'][$typeKey]['used'],
                                    'label' => 'Tidak Layak',
                                    'sebab' => $sebabSim,
                                    'rank' => $curRank,
                                    'kuota' => $kuota,
                                    'lokasi_id' => $lid,
                                    'petak_need' => $petakNeed,
                                    'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                                ];
                            } else {
                                // Melebihi kuota utama DAN had 10% senarai simpanan -> Tidak Layak (bukan simpanan)
                                $usedPerGroup[$gKey]['melebihi_simpanan_count']++;
                                $usedPerGroup[$gKey]['by_type'][$typeKey]['overflow_count']++;
                                $sebabPenuh = ($typeQuota > 0)
                                    ? 'Tidak Layak • Kuota ' . $typeLabel . ' (' . $typeQuota . ') & had simpanan 10% (' . $typeSimLimit . ') telah penuh'
                                    : 'Kuota ' . $typeLabel . ' belum ditetapkan / tidak ditawarkan';

                                $result['by_id'][$appId] = [
                                    'is_layak' => false,
                                    'is_tidak_hadir' => false,
                                    'is_simpanan' => false,
                                    'is_melebihi_simpanan' => true,
                                    'is_gantian' => false,
                                    'in_original_quota' => false,
                                    'simpanan_rank' => null,
                                    'simpanan_limit' => $typeSimLimit,
                                    'petak_type' => $typeKey,
                                    'petak_type_label' => $typeLabel,
                                    'type_kuota' => $typeQuota,
                                    'type_used' => $usedPerGroup[$gKey]['by_type'][$typeKey]['used'],
                                    'label' => 'Tidak Layak',
                                    'sebab' => $sebabPenuh,
                                    'rank' => $curRank,
                                    'kuota' => $kuota,
                                    'lokasi_id' => $lid,
                                    'petak_need' => $petakNeed,
                                    'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                                ];
                            }
                        }
                    }
                } elseif ($status === 'Ditolak') {
                    $result['by_id'][$appId] = [
                        'is_layak' => false,
                        'is_tidak_hadir' => false,
                        'is_simpanan' => false,
                        'is_melebihi_simpanan' => false,
                        'is_gantian' => false,
                        'in_original_quota' => false,
                        'simpanan_rank' => null,
                        'simpanan_limit' => $typeSimLimit,
                        'petak_type' => $typeKey,
                        'petak_type_label' => $typeLabel,
                        'type_kuota' => $typeQuota,
                        'type_used' => $usedPerGroup[$gKey]['by_type'][$typeKey]['used'],
                        'label' => 'Tidak Layak',
                        'sebab' => 'Permohonan ditolak',
                        'rank' => null,
                        'kuota' => $kuota,
                        'lokasi_id' => $lid,
                        'petak_need' => $petakNeed,
                        'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                    ];
                } else {
                    $result['by_id'][$appId] = [
                        'is_layak' => false,
                        'is_tidak_hadir' => false,
                        'is_simpanan' => false,
                        'is_melebihi_simpanan' => false,
                        'is_gantian' => false,
                        'in_original_quota' => false,
                        'simpanan_rank' => null,
                        'simpanan_limit' => $typeSimLimit,
                        'petak_type' => $typeKey,
                        'petak_type_label' => $typeLabel,
                        'type_kuota' => $typeQuota,
                        'type_used' => $usedPerGroup[$gKey]['by_type'][$typeKey]['used'],
                        'label' => 'Tidak Layak',
                        'sebab' => $status !== '' ? $status : 'Belum diluluskan',
                        'rank' => null,
                        'kuota' => $kuota,
                        'lokasi_id' => $lid,
                        'petak_need' => $petakNeed,
                        'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                    ];
                }
            }
        }
        if ($appStmt) {
            $appStmt->close();
        }

        // Kemaskini ringkasan setiap lokasi termasuk baki slot gantian & status penuh mengikut jenis petak
        foreach ($usedPerGroup as $gKey => $grp) {
            $lid = (int)$grp['lokasi_id'];
            $kuota = (int)$grp['kuota'];
            $activePetak = (int)$grp['active_petak'];
            $freedFromNoShow = max(0, (int)$grp['tidak_hadir_petak'] - (int)$grp['gantian_aktif_petak']);
            $remainingCap = max(0, $kuota - $activePetak);
            $slotGantian = min($remainingCap, $freedFromNoShow);

            foreach ($grp['by_type'] as $tk => $tInfo) {
                $tLimit = (int)$tInfo['kuota'] + (int)$tInfo['simpanan_limit'];
                $tUsedTotal = (int)$tInfo['used'] + (int)$tInfo['simpanan_count'];
                $grp['by_type'][$tk]['total_limit'] = $tLimit;
                $grp['by_type'][$tk]['total_used'] = $tUsedTotal;
                $grp['by_type'][$tk]['is_full'] = ($tLimit <= 0) || ($tUsedTotal >= $tLimit);
            }

            $grp['slot_gantian_tersedia'] = $slotGantian;
            $result['location_summary'][$lid] = $grp;
            if (!empty($grp['nama_lokasi'])) {
                $result['location_summary_by_name'][strtolower($grp['nama_lokasi'])] = $grp;
            }
        }

        return $result;
    }
}

if (!function_exists('generateNoRujukanPermohonan')) {
    /**
     * Jana nombor rujukan permohonan mengikut tahun bazar (cth: #MPM-2027-00001)
     * Setiap tahun bazar baharu bermula semula dari 00001 secara automatik.
     */
    function generateNoRujukanPermohonan($conn, $tahunBazar = null) {
        $yrStr = preg_replace('/[^0-9]/', '', (string)($tahunBazar ?? ''));
        if (strlen($yrStr) !== 4) {
            $yrStr = date('Y');
        }
        $prefix = '#MPM-' . $yrStr . '-';
        $maxSeq = 0;

        if ($conn instanceof mysqli) {
            $likePrefix = $prefix . '%';
            $stmt = $conn->prepare("SELECT no_rujukan FROM permohonan_bazar WHERE no_rujukan LIKE ?");
            if ($stmt) {
                $stmt->bind_param("s", $likePrefix);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        if (preg_match('/^#MPM-\d{4}-(\d+)$/', trim((string)$r['no_rujukan']), $m)) {
                            $val = (int)$m[1];
                            if ($val > $maxSeq) {
                                $maxSeq = $val;
                            }
                        }
                    }
                }
                $stmt->close();
            }
        }

        $nextSeq = $maxSeq + 1;
        return $prefix . str_pad((string)$nextSeq, 5, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('formatNoRujukan')) {
    /**
     * Dapatkan paparan nombor rujukan rasmi (#MPM-YYYY-00001).
     * Menerima array rekod permohonan atau integer ID permohonan.
     */
    function formatNoRujukan($rowOrId, $dbConn = null) {
        static $refCache = [];
        global $conn;
        $activeConn = ($dbConn instanceof mysqli) ? $dbConn : (($conn instanceof mysqli) ? $conn : null);

        if (is_array($rowOrId)) {
            $existing = trim((string)($rowOrId['no_rujukan'] ?? ''));
            if ($existing !== '' && strpos($existing, '#MPM-') === 0) {
                if (preg_match('/^#MPM-\d{4}-\d+$/', $existing)) {
                    return $existing;
                }
            }
            $id = (int)($rowOrId['id'] ?? 0);
            $tahunFallback = preg_replace('/[^0-9]/', '', (string)($rowOrId['tahun_bazar'] ?? ''));
        } else {
            $id = (int)$rowOrId;
            $tahunFallback = '';
        }

        if ($id > 0) {
            if (isset($refCache[$id])) {
                return $refCache[$id];
            }
            if ($activeConn instanceof mysqli) {
                $stmt = $activeConn->prepare("SELECT no_rujukan, tahun_bazar FROM permohonan_bazar WHERE id = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($res && $r = $res->fetch_assoc()) {
                        $dbRef = trim((string)($r['no_rujukan'] ?? ''));
                        if ($dbRef !== '') {
                            $refCache[$id] = $dbRef;
                            $stmt->close();
                            return $dbRef;
                        }
                        if ($tahunFallback === '' && !empty($r['tahun_bazar'])) {
                            $tahunFallback = preg_replace('/[^0-9]/', '', (string)$r['tahun_bazar']);
                        }
                    }
                    $stmt->close();
                }
            }
            $yr = (strlen($tahunFallback) === 4) ? $tahunFallback : date('Y');
            $fallback = '#MPM-' . $yr . '-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
            $refCache[$id] = $fallback;
            return $fallback;
        }

        if (is_array($rowOrId) && !empty($rowOrId['no_rujukan'])) {
            return (string)$rowOrId['no_rujukan'];
        }
        return 'MPM-' . date('Ymd');
    }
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

if (!function_exists('formatNoKp')) {
    function formatNoKp($raw) {
        $digits = preg_replace('/\D/', '', (string)$raw);
        if (strlen($digits) === 12) {
            return substr($digits, 0, 6) . '-' . substr($digits, 6, 2) . '-' . substr($digits, 8, 4);
        }
        return trim((string)$raw);
    }
}

if (!function_exists('isJohorIc')) {
    function isJohorIc($raw) {
        $formatted = formatNoKp($raw);
        return (bool)preg_match('/^\d{6}-(01|21|22|23|24)-\d{4}$/', $formatted);
    }
}

if (!function_exists('getPoskodDaerahMuar')) {
    function getPoskodDaerahMuar() {
        return [
            '84000' => '84000 - Muar (Bandar Maharani, Sg. Abong, Sg. Terap, Bukit Treh, Jln Bakri Batu 1-3, Jln Salleh, Jln Temenggong Ahmad)',
            '84010' => '84010 - Muar (Parit Bakar)',
            '84030' => '84030 - Muar (Bukit Kepong)',
            '84040' => '84040 - Muar (Lenga)',
            '84050' => '84050 - Muar (Air Hitam)',
            '84060' => '84060 - Muar (Bukit Naning)',
            '84100' => '84100 - Muar (Sg. Abong)',
            '84150' => '84150 - Parit Jawa',
            '84160' => '84160 - Parit Jawa (Seri Menanti)',
            '84200' => '84200 - Bakri',
            '84300' => '84300 - Bukit Pasir',
            '84500' => '84500 - Panchor',
            '84600' => '84600 - Pagoh',
            '84610' => '84610 - Pagoh / Sungai Balang',
            '83600' => '83600 - Semerah (Sempadan Mukim Sungai Balang)',
        ];
    }
}

if (!function_exists('isPoskodMuar')) {
    function isPoskodMuar($poskod) {
        $kod = preg_replace('/\D/', '', trim((string)$poskod));
        $list = getPoskodDaerahMuar();
        return isset($list[$kod]);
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
