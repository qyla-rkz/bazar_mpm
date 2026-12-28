<?php
// api/security_helpers.php
// Pusat fungsi keselamatan untuk SMART BAZAR@MUAR (MPM)
// Mengandungi: Security Headers, Session Hardening, CSRF, Rate Limiting & Audit Trail

if (!function_exists('applySecurityHeaders')) {
    function applySecurityHeaders() {
        if (php_sapi_name() === 'cli' || headers_sent()) {
            return;
        }
        @header_remove('X-Powered-By');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
        if (function_exists('isHttpsRequest') && isHttpsRequest()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

if (!function_exists('secureDocumentUrl')) {
    /**
     * Tukar laluan fail dalam uploads/permohonan/ kepada URL pelayan dokumen terlindung (api/view_document.php).
     */
    function secureDocumentUrl(string $path, string $prefix = '../'): string {
        $trimmed = trim($path);
        if ($trimmed === '') {
            return '';
        }
        if (strpos($trimmed, 'http://') === 0 || strpos($trimmed, 'https://') === 0 || strpos($trimmed, 'api/view_document.php') !== false) {
            return $trimmed;
        }
        $clean = ltrim(preg_replace('#^(\.\./|\./)+#', '', str_replace('\\', '/', $trimmed)), '/');
        if (strpos($clean, 'uploads/permohonan/') === 0) {
            return $prefix . 'api/view_document.php?file=' . rawurlencode($clean);
        }
        return $prefix . $clean;
    }
}

if (!function_exists('isHttpsRequest')) {
    function isHttpsRequest(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $proto = strtolower(trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
            if ($proto === 'https') {
                return true;
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
            return true;
        }
        if (!empty($_SERVER['HTTP_CF_VISITOR']) && stripos((string)$_SERVER['HTTP_CF_VISITOR'], 'https') !== false) {
            return true;
        }
        return false;
    }
}

if (!function_exists('configureSecureSession')) {
    function configureSecureSession() {
        if (php_sapi_name() === 'cli') {
            return;
        }
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.use_only_cookies', '1');
            @ini_set('session.cookie_httponly', '1');

            $isHttps = isHttpsRequest();

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}

if (!function_exists('enforceSessionTimeout')) {
    function enforceSessionTimeout($timeoutSeconds = 330, $redirectUrl = '../login_administrator.php?timeout=1') {
        if (session_status() === PHP_SESSION_NONE) {
            configureSecureSession();
            session_start();
        }

        if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) >= $timeoutSeconds) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'] ?? '',
                    (bool)$params['secure'],
                    (bool)$params['httponly']
                );
            }
            @session_destroy();

            if (!headers_sent()) {
                header('Location: ' . $redirectUrl);
                exit;
            }
            echo '<script>window.location.href=' . json_encode($redirectUrl) . ';</script>';
            exit;
        }

        $_SESSION['last_activity'] = time();
    }
}

if (!function_exists('getCsrfToken')) {
    function getCsrfToken() {
        if (session_status() === PHP_SESSION_NONE) {
            configureSecureSession();
            session_start();
        }
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrfField')) {
    function csrfField() {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken($token = null) {
        if (session_status() === PHP_SESSION_NONE) {
            configureSecureSession();
            session_start();
        }
        $submitted = $token;
        if ($submitted === null) {
            $submitted = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        }
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($submitted) || !is_string($expected) || $submitted === '' || $expected === '') {
            return false;
        }
        return hash_equals($expected, $submitted);
    }
}

if (!function_exists('getClientIp')) {
    function getClientIp() {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return substr(trim((string)$ip), 0, 45);
    }
}

if (!function_exists('initSecurityTables')) {
    function initSecurityTables($conn) {
        if (!$conn) {
            return;
        }
        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS `login_attempts` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `ip_address` VARCHAR(45) NOT NULL,
                    `identifier` VARCHAR(191) NOT NULL DEFAULT '',
                    `portal` VARCHAR(30) NOT NULL DEFAULT 'admin',
                    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY `idx_ip_portal_time` (`ip_address`, `portal`, `attempted_at`),
                    KEY `idx_id_portal_time` (`identifier`, `portal`, `attempted_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $conn->query("
                CREATE TABLE IF NOT EXISTS `audit_log` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT NULL,
                    `user_identifier` VARCHAR(150) NULL,
                    `user_nama` VARCHAR(150) NULL,
                    `peranan` VARCHAR(50) NULL,
                    `tindakan` VARCHAR(120) NOT NULL,
                    `sasaran_id` VARCHAR(100) NULL,
                    `keterangan` TEXT NULL,
                    `alamat_ip` VARCHAR(45) NULL,
                    `user_agent` VARCHAR(255) NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY `idx_tindakan` (`tindakan`),
                    KEY `idx_user_id` (`user_id`),
                    KEY `idx_created_at` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        } catch (Throwable $e) {
            // Jangan ganggu operasi sistem jika ralat penciptaan jadual
        }
    }
}

if (!function_exists('checkLoginRateLimit')) {
    function checkLoginRateLimit($conn, $identifier = '', $portal = 'admin', $maxAttempts = 5, $windowMinutes = 15) {
        $result = ['blocked' => false, 'remaining_minutes' => 0, 'attempts' => 0];
        if (!$conn) {
            return $result;
        }

        try {
            $ip = getClientIp();
            $normId = strtolower(trim((string)$identifier));
            $cutoff = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));

            if ($normId !== '') {
                $stmt = $conn->prepare("
                    SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest
                    FROM login_attempts
                    WHERE portal = ? AND attempted_at >= ?
                      AND (ip_address = ? OR identifier = ?)
                ");
                if ($stmt) {
                    $stmt->bind_param('ssss', $portal, $cutoff, $ip, $normId);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
            } else {
                $stmt = $conn->prepare("
                    SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest
                    FROM login_attempts
                    WHERE portal = ? AND attempted_at >= ? AND ip_address = ?
                ");
                if ($stmt) {
                    $stmt->bind_param('sss', $portal, $cutoff, $ip);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
            }

            $cnt = (int)($row['cnt'] ?? 0);
            $result['attempts'] = $cnt;
            if ($cnt >= $maxAttempts) {
                $oldestTs = !empty($row['oldest']) ? strtotime($row['oldest']) : time();
                $unlockTs = $oldestTs + ($windowMinutes * 60);
                $remainingSec = max(60, $unlockTs - time());
                $result['blocked'] = true;
                $result['remaining_minutes'] = (int)ceil($remainingSec / 60);
            }
        } catch (Throwable $e) {
            // Abaikan ralat jika jadual belum tersedia
        }

        return $result;
    }
}

if (!function_exists('recordFailedLogin')) {
    function recordFailedLogin($conn, $identifier = '', $portal = 'admin') {
        if (!$conn) {
            return;
        }
        try {
            $ip = getClientIp();
            $normId = strtolower(trim((string)$identifier));
            $stmt = $conn->prepare("INSERT INTO login_attempts (ip_address, identifier, portal, attempted_at) VALUES (?, ?, ?, NOW())");
            if ($stmt) {
                $stmt->bind_param('sss', $ip, $normId, $portal);
                $stmt->execute();
                $stmt->close();
            }
            // Bersihkan rekod lama (> 24 jam)
            $conn->query("DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
        } catch (Throwable $e) {
            // Abaikan
        }
    }
}

if (!function_exists('clearFailedLogins')) {
    function clearFailedLogins($conn, $identifier = '', $portal = 'admin') {
        if (!$conn) {
            return;
        }
        try {
            $ip = getClientIp();
            $normId = strtolower(trim((string)$identifier));
            if ($normId !== '') {
                $stmt = $conn->prepare("DELETE FROM login_attempts WHERE portal = ? AND (ip_address = ? OR identifier = ?)");
                if ($stmt) {
                    $stmt->bind_param('sss', $portal, $ip, $normId);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                $stmt = $conn->prepare("DELETE FROM login_attempts WHERE portal = ? AND ip_address = ?");
                if ($stmt) {
                    $stmt->bind_param('ss', $portal, $ip);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        } catch (Throwable $e) {
            // Abaikan
        }
    }
}

if (!function_exists('logAuditActivity')) {
    function logAuditActivity($conn, $tindakan, $keterangan = '', $sasaranId = null, $overrideUser = null) {
        if (!$conn) {
            return;
        }
        try {
            $userId = $overrideUser['user_id'] ?? ($_SESSION['user_id'] ?? ($_SESSION['peniaga_id'] ?? null));
            $userIdentifier = $overrideUser['user_identifier'] ?? (
                $_SESSION['user_staf'] ?? (
                    $_SESSION['peniaga_username'] ?? (
                        $_SESSION['user_emel'] ?? 'guest'
                    )
                )
            );
            $userNama = $overrideUser['user_nama'] ?? (
                $_SESSION['user_nama'] ?? (
                    $_SESSION['peniaga_nama'] ?? 'Tetamu'
                )
            );
            $peranan = $overrideUser['peranan'] ?? (
                $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? 'Tetamu')
            );

            $ip = getClientIp();
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $sasaranStr = ($sasaranId !== null && $sasaranId !== '') ? (string)$sasaranId : null;
            $userIdInt = ($userId !== null && is_numeric($userId)) ? (int)$userId : null;

            $stmt = $conn->prepare("
                INSERT INTO audit_log (user_id, user_identifier, user_nama, peranan, tindakan, sasaran_id, keterangan, alamat_ip, user_agent)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($stmt) {
                $stmt->bind_param(
                    'issssssss',
                    $userIdInt,
                    $userIdentifier,
                    $userNama,
                    $peranan,
                    $tindakan,
                    $sasaranStr,
                    $keterangan,
                    $ip,
                    $ua
                );
                $stmt->execute();
                $stmt->close();
            }
        } catch (Throwable $e) {
            // Jangan gagalkan operasi utama jika audit log gagal
        }
    }
}

if (!function_exists('requireStaffRole')) {
    /**
     * Kuatkuasakan kawalan akses peranan (RBAC) bagi halaman / API Staf (Staf, Ketua Jabatan & Super Admin).
     * Menyekat sesi Peniaga walaupun berlaku pertindihan ID antara jadual peniaga dan pengguna.
     */
    function requireStaffRole(array $allowedRoles = ['Staf', 'Ketua Jabatan', 'Super Admin'], string $redirectUrl = '../login_administrator.php', bool $isJson = false) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $accountType = $_SESSION['account_type'] ?? '';
        $role = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
        $isValidStaff = (
            $accountType !== 'peniaga'
            && !empty($_SESSION['user_id'])
            && in_array($role, $allowedRoles, true)
        );
        if (!$isValidStaff) {
            if ($isJson) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Akses ditolak. Peranan tidak dibenarkan.']);
                exit;
            }
            header('Location: ' . $redirectUrl);
            exit;
        }
    }
}

if (!function_exists('requirePeniagaAuth')) {
    /**
     * Kuatkuasakan kawalan akses bagi halaman Peniaga.
     * Menyekat sesi Staf (Admin / Super Admin) daripada membuka halaman Peniaga secara tidak sengaja.
     */
    function requirePeniagaAuth(string $redirectUrl = '../login_peniaga.php') {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $accountType = $_SESSION['account_type'] ?? '';
        $role = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
        $isStaffSession = ($accountType === 'staff' || in_array($role, ['Staf', 'Ketua Jabatan', 'Admin', 'Super Admin'], true));
        $hasPeniagaIdentity = !empty($_SESSION['peniaga_id']);
        if ($isStaffSession || !$hasPeniagaIdentity) {
            header('Location: ' . $redirectUrl);
            exit;
        }
        global $conn;
        if (isset($conn) && function_exists('enforceMaintenanceMode')) {
            enforceMaintenanceMode($conn, '../maintenance.php');
        }
    }
}

if (!function_exists('isMaintenanceMode')) {
    /**
     * Semak sama ada mod penyelenggaraan diaktifkan dalam jadual system_settings.
     */
    function isMaintenanceMode($conn): bool {
        if (!$conn) {
            return false;
        }
        try {
            $res = @$conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
            if ($res && $row = $res->fetch_assoc()) {
                return trim((string)($row['setting_value'] ?? '0')) === '1';
            }
        } catch (Throwable $e) {
            // Abaikan jika jadual belum wujud
        }
        return false;
    }
}

if (!function_exists('enforceMaintenanceMode')) {
    /**
     * Arahkan pengguna awam & Peniaga ke halaman penyelenggaraan jika maintenance_mode = 1.
     * Staf (Admin / Super Admin) dikecualikan.
     */
    function enforceMaintenanceMode($conn, string $maintenanceUrl = 'maintenance.php') {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $role = $_SESSION['user_peranan'] ?? ($_SESSION['peranan'] ?? '');
        if (in_array($role, ['Staf', 'Ketua Jabatan', 'Admin', 'Super Admin'], true) && ($_SESSION['account_type'] ?? '') !== 'peniaga') {
            return;
        }
        if (isMaintenanceMode($conn)) {
            header('Location: ' . $maintenanceUrl);
            exit;
        }
    }
}

if (!function_exists('initTabSessionToken')) {
    /**
     * Jana token sesi khas untuk tab semasa ketika log masuk.
     */
    function initTabSessionToken() {
        $_SESSION['tab_token'] = bin2hex(random_bytes(16));
        $_SESSION['tab_token_init'] = true;
    }
}

if (!function_exists('renderTabSessionGuard')) {
    /**
     * Auto-logout jika halaman sistem dibuka di tab baharu / tab diduplikasi,
     * serta auto-logout selepas tempoh tanpa aktiviti (default: 300 saat / 5 minit).
     */
    function renderTabSessionGuard(string $logoutUrl = 'logout.php', int $idleTimeoutSeconds = 300) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (empty($_SESSION['tab_token'])) {
                $_SESSION['tab_token'] = bin2hex(random_bytes(16));
                $_SESSION['tab_token_init'] = true;
            }
            $tabToken = (string)$_SESSION['tab_token'];
            $isFirstLoad = !empty($_SESSION['tab_token_init']);
            if ($isFirstLoad) {
                $_SESSION['tab_token_init'] = false;
            }
        } else {
            $tabToken = '';
            $isFirstLoad = false;
        }

        $timeoutUrl = $logoutUrl . (strpos($logoutUrl, '?') === false ? '?timeout=1' : '&timeout=1');
        $jsTimeoutLogout = json_encode($timeoutUrl);
        $jsTabToken = json_encode($tabToken);
        $jsIsFirstLoad = $isFirstLoad ? 'true' : 'false';
        $idleMs = max(30, $idleTimeoutSeconds) * 1000;

        echo "<script>(function(){"
            . "var TAB_KEY='smartbazar_tab_token';"
            . "var SERVER_TOKEN={$jsTabToken};"
            . "var IS_FIRST_LOAD={$jsIsFirstLoad};"
            . "var IDLE_MS={$idleMs};"
            . "var PING_MS=30000;"
            . "var LOGOUT_URL={$jsTimeoutLogout};"
            . "var loggedOut=false;"
            . "function triggerLogout(){if(loggedOut)return;loggedOut=true;try{sessionStorage.removeItem(TAB_KEY);}catch(e){}window.location.replace(LOGOUT_URL);}"
            . "if(SERVER_TOKEN){"
            . "try{"
            . "if(IS_FIRST_LOAD){sessionStorage.setItem(TAB_KEY,SERVER_TOKEN);}"
            . "else{var stored=sessionStorage.getItem(TAB_KEY);if(stored!==SERVER_TOKEN){triggerLogout();return;}}"
            . "}catch(e){}"
            . "if(typeof BroadcastChannel!=='undefined'){"
            . "try{"
            . "var tabId=Math.random().toString(36).slice(2)+Date.now();"
            . "var bc=new BroadcastChannel('smartbazar_tab_guard_'+SERVER_TOKEN);"
            . "bc.onmessage=function(ev){"
            . "if(!ev||!ev.data||ev.data.id===tabId)return;"
            . "if(ev.data.type==='NEW_TAB_CHECK'){bc.postMessage({type:'TAB_ACTIVE',id:tabId});}"
            . "else if(ev.data.type==='TAB_ACTIVE'){triggerLogout();}"
            . "};"
            . "bc.postMessage({type:'NEW_TAB_CHECK',id:tabId});"
            . "}catch(e){}"
            . "}"
            . "}"
            . "var lastActivity=Date.now();"
            . "var lastPing=Date.now();"
            . "function sendPing(){lastPing=Date.now();try{fetch('../api/session_ping.php',{credentials:'same-origin',cache:'no-store'}).then(function(r){if(r.status===401)triggerLogout();}).catch(function(){});}catch(e){}}"
            . "function markActivity(){var now=Date.now();lastActivity=now;if(now-lastPing>=PING_MS){sendPing();}}"
            . "['mousemove','mousedown','keydown','scroll','touchstart','click','input','change','focus'].forEach(function(ev){window.addEventListener(ev,markActivity,{passive:true});});"
            . "document.addEventListener('visibilitychange',function(){if(document.visibilityState==='visible'){if(Date.now()-lastActivity>=IDLE_MS){triggerLogout();}else if(Date.now()-lastPing>=PING_MS){sendPing();}}});"
            . "setInterval(function(){if(Date.now()-lastActivity>=IDLE_MS){triggerLogout();}},5000);"
            . "})();</script>\n";
    }
}

if (!function_exists('isPostSizeExceeded')) {
    function isPostSizeExceeded(): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        return ($contentLength > 0 && empty($_POST) && empty($_FILES));
    }
}

if (!function_exists('getUploadErrorMessage')) {
    function getUploadErrorMessage(int $errorCode, string $label = 'Fail', string $limitText = ''): string {
        switch ($errorCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $extra = $limitText !== '' ? ' (had maksimum ' . $limitText . ')' : '';
                return 'Saiz ' . $label . ' terlalu besar dan melebihi had muat naik pelayan' . $extra . '. Sila mampatkan fail dan cuba lagi.';
            case UPLOAD_ERR_PARTIAL:
                return 'Muat naik ' . $label . ' terputus separuh jalan (sambungan internet tidak stabil). Sila cuba lagi.';
            case UPLOAD_ERR_NO_FILE:
                return 'Sila muat naik: ' . $label . '.';
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
                return 'Ralat pelayan semasa memproses ' . $label . '. Sila cuba sebentar lagi.';
            default:
                return $label . ' gagal dimuat naik. Sila cuba lagi.';
        }
    }
}

if (!function_exists('isValidPdfUpload')) {
    /**
     * Sahkan fail PDF secara tepat dan serasi dengan aplikasi pengimbas telefon/tablet
     * (CamScanner, Adobe Scan, iOS Notes, WhatsApp PDF, dsb.) yang kadang-kadang
     * menghantar MIME type application/x-pdf atau application/octet-stream.
     */
    function isValidPdfUpload(string $tmpPath, string $originalName = ''): bool {
        if ($tmpPath === '' || !is_readable($tmpPath)) {
            return false;
        }

        // Semak sambungan fail jika wujud (sesetengah telefon Android tidak sertakan extension dari content provider)
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext !== '' && $ext !== 'pdf') {
            return false;
        }

        // Semak magic bytes %PDF- dalam 1024 bait pertama (mengikut spesifikasi PDF)
        $fh = @fopen($tmpPath, 'rb');
        if (!$fh) {
            return false;
        }
        $header = fread($fh, 1024);
        fclose($fh);

        if ($header === false || strpos($header, '%PDF-') === false) {
            return false;
        }

        // Semak MIME type menggunakan finfo jika tersedia
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = strtolower((string)@finfo_file($finfo, $tmpPath));
                @finfo_close($finfo);
                $allowedPdfMimes = [
                    'application/pdf',
                    'application/x-pdf',
                    'application/acrobat',
                    'application/vnd.pdf',
                    'text/pdf',
                    'text/x-pdf',
                    'application/octet-stream',
                    'binary/octet-stream',
                ];
                if ($mime !== '' && !in_array($mime, $allowedPdfMimes, true)) {
                    return false;
                }
            }
        }

        return true;
    }
}

// Laksanakan header keselamatan dan parameter kuki sesi secara automatik
applySecurityHeaders();
configureSecureSession();
