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
    $chkEmptyRef = $conn->query("SELECT id, COALESCE(NULLIF(tahun_bazar, ''), YEAR(created_at), YEAR(CURDATE())) AS thn FROM permohonan_bazar WHERE no_rujukan IS NULL OR no_rujukan = '' ORDER BY thn ASC, created_at ASC, id ASC");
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
} catch (Throwable $e) {}

// Inisialisasi jadual keselamatan (login_attempts & audit_log)
initSecurityTables($conn);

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

if (!function_exists('getQuotaEligibilityData')) {
    /**
     * Kira kelayakan tapak bagi setiap permohonan mengikut kuota petak setiap lokasi & tahun
     * berdasarkan susunan masa penghantaran (siapa hantar dahulu: created_at ASC, id ASC),
     * termasuk sokongan penandaan Tidak Hadir & penarikan nama daripada Senarai Simpanan (Gantian).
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
            $ptStmt = $conn->prepare("SELECT lokasi_id, tahun, jumlah_petak FROM petak_tahunan WHERE tahun = ?");
            if ($ptStmt) {
                $tStr = (string)$tahun;
                $ptStmt->bind_param("s", $tStr);
                $ptStmt->execute();
                $ptRes = $ptStmt->get_result();
            } else {
                $ptRes = false;
            }
        } else {
            $ptRes = $conn->query("SELECT lokasi_id, tahun, jumlah_petak FROM petak_tahunan");
        }
        if ($ptRes) {
            while ($pt = $ptRes->fetch_assoc()) {
                $key = (string)$pt['tahun'] . '|' . (int)$pt['lokasi_id'];
                $yearlyQuotas[$key] = max(0, (int)$pt['jumlah_petak']);
            }
        }
        if ($ptStmt) {
            $ptStmt->close();
        }

        $getQuota = function($thn, $lid) use ($yearlyQuotas, $baseQuotas) {
            $key = (string)$thn . '|' . (int)$lid;
            if (isset($yearlyQuotas[$key]) && $yearlyQuotas[$key] > 0) {
                return $yearlyQuotas[$key];
            }
            return $baseQuotas[(int)$lid]['bil_petak_mpm'] ?? 0;
        };

        if ($tahun !== '' && $tahun !== null) {
            foreach ($baseQuotas as $lid => $info) {
                $q = $getQuota($tahun, $lid);
                $result['location_quotas'][$lid] = $q;
                $initSum = [
                    'lokasi_id' => $lid,
                    'nama_lokasi' => $info['nama_lokasi'],
                    'kuota' => $q,
                    'orig_petak' => 0,
                    'active_petak' => 0,
                    'layak_count' => 0,
                    'tidak_hadir_count' => 0,
                    'tidak_hadir_petak' => 0,
                    'gantian_aktif_count' => 0,
                    'gantian_aktif_petak' => 0,
                    'simpanan_count' => 0,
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
                $kuota = $getQuota($thn, $lid);

                if (!isset($usedPerGroup[$gKey])) {
                    $usedPerGroup[$gKey] = [
                        'lokasi_id' => $lid,
                        'nama_lokasi' => $baseQuotas[$lid]['nama_lokasi'] ?? trim((string)($row['lokasi_bazar'] ?? '')),
                        'kuota' => $kuota,
                        'orig_petak' => 0,
                        'active_petak' => 0,
                        'rank' => 0,
                        'layak_count' => 0,
                        'tidak_hadir_count' => 0,
                        'tidak_hadir_petak' => 0,
                        'gantian_aktif_count' => 0,
                        'gantian_aktif_petak' => 0,
                        'simpanan_count' => 0
                    ];
                }

                $status = trim((string)($row['status'] ?? ''));
                $pilihan = trim((string)($row['pilihan_petak'] ?? '1 Petak'));
                $petakNeed = (strpos($pilihan, '2') !== false) ? 2 : 1;
                $kehadiran = trim((string)($row['status_kehadiran_undi'] ?? 'Belum Disahkan'));
                $gantian = trim((string)($row['status_gantian'] ?? 'Tiada'));

                if ($status === 'Diluluskan') {
                    $usedPerGroup[$gKey]['rank']++;
                    $curRank = $usedPerGroup[$gKey]['rank'];

                    // Semak kedudukan dalam kuota asal (sebelum gantian)
                    if ($kuota > 0 && ($usedPerGroup[$gKey]['orig_petak'] + $petakNeed) <= $kuota) {
                        $usedPerGroup[$gKey]['orig_petak'] += $petakNeed;

                        if ($kehadiran === 'Tidak Hadir') {
                            $usedPerGroup[$gKey]['tidak_hadir_count']++;
                            $usedPerGroup[$gKey]['tidak_hadir_petak'] += $petakNeed;
                            $result['by_id'][$appId] = [
                                'is_layak' => false,
                                'is_tidak_hadir' => true,
                                'is_simpanan' => false,
                                'is_gantian' => false,
                                'in_original_quota' => true,
                                'simpanan_rank' => null,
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
                            $result['by_id'][$appId] = [
                                'is_layak' => true,
                                'is_tidak_hadir' => false,
                                'is_simpanan' => false,
                                'is_gantian' => false,
                                'in_original_quota' => true,
                                'simpanan_rank' => null,
                                'label' => 'Layak',
                                'sebab' => 'Dalam kuota (' . $usedPerGroup[$gKey]['active_petak'] . '/' . $kuota . ' petak)',
                                'rank' => $curRank,
                                'kuota' => $kuota,
                                'lokasi_id' => $lid,
                                'petak_need' => $petakNeed,
                                'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                            ];
                        }
                    } else {
                        // Di luar kuota asal -> Senarai Simpanan atau telah ditarik sebagai Gantian
                        if ($gantian === 'Dipilih Gantian') {
                            if ($kehadiran === 'Tidak Hadir') {
                                $usedPerGroup[$gKey]['tidak_hadir_count']++;
                                $result['by_id'][$appId] = [
                                    'is_layak' => false,
                                    'is_tidak_hadir' => true,
                                    'is_simpanan' => false,
                                    'is_gantian' => true,
                                    'in_original_quota' => false,
                                    'simpanan_rank' => null,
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
                                    'is_gantian' => true,
                                    'in_original_quota' => false,
                                    'simpanan_rank' => null,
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
                            $usedPerGroup[$gKey]['simpanan_count']++;
                            $sRank = $usedPerGroup[$gKey]['simpanan_count'];
                            $result['by_id'][$appId] = [
                                'is_layak' => false,
                                'is_tidak_hadir' => false,
                                'is_simpanan' => true,
                                'is_gantian' => false,
                                'in_original_quota' => false,
                                'simpanan_rank' => $sRank,
                                'label' => 'Tidak Layak',
                                'sebab' => ($kuota > 0)
                                    ? 'Senarai simpanan (#' . $sRank . ') • Melebihi kuota (' . $kuota . ' petak)'
                                    : 'Kuota tapak belum ditetapkan',
                                'rank' => $curRank,
                                'kuota' => $kuota,
                                'lokasi_id' => $lid,
                                'petak_need' => $petakNeed,
                                'petak_terkumpul' => $usedPerGroup[$gKey]['active_petak']
                            ];
                        }
                    }
                } elseif ($status === 'Ditolak') {
                    $result['by_id'][$appId] = [
                        'is_layak' => false,
                        'is_tidak_hadir' => false,
                        'is_simpanan' => false,
                        'is_gantian' => false,
                        'in_original_quota' => false,
                        'simpanan_rank' => null,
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
                        'is_gantian' => false,
                        'in_original_quota' => false,
                        'simpanan_rank' => null,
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

        // Kemaskini ringkasan setiap lokasi termasuk baki slot gantian tersedia
        foreach ($usedPerGroup as $gKey => $grp) {
            $lid = (int)$grp['lokasi_id'];
            $kuota = (int)$grp['kuota'];
            $activePetak = (int)$grp['active_petak'];
            $freedFromNoShow = max(0, (int)$grp['tidak_hadir_petak'] - (int)$grp['gantian_aktif_petak']);
            $remainingCap = max(0, $kuota - $activePetak);
            $slotGantian = min($remainingCap, $freedFromNoShow);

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
