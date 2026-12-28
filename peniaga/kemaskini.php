<?php
/**
 * MODUL KEMASKINI PENIAGA (Senarai & Borang Pembetulan Dokumen)
 * Sistem Bazar Ramadan MPM
 */

require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$edit_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $edit_id = (int)$_POST['id'];
}

$loginRedirectUrl = ($edit_id > 0)
    ? ('../login_peniaga.php?next=kemaskini&id=' . $edit_id)
    : '../login_peniaga.php';

requirePeniagaAuth($loginRedirectUrl);

// Jika tiada ID permohonan yang spesifik dipilih, alihkan terus ke Sejarah Permohonan
if ($edit_id <= 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: sejarah.php');
    exit;
}

// Jika ada parameter ID atau permintaan POST kemaskini, paparkan borang kemaskini
if ($edit_id > 0 || $_SERVER['REQUEST_METHOD'] === 'POST') {
?>
<?php
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK LOGIN
========================================================= */

requirePeniagaAuth('../login_peniaga.php');


/* =========================================================
   LOGGED IN PENIAGA
========================================================= */

$userEmail = $_SESSION['user_emel'] ?? ($_SESSION['peniaga_emel'] ?? '');
$userName  = $_SESSION['user_nama'] ?? ($_SESSION['peniaga_nama'] ?? 'Pemohon');
$peniagaUsername = $_SESSION['peniaga_username'] ?? '';
$userNoKp  = $_SESSION['peniaga_no_kp'] ?? ($_SESSION['user_no_kp'] ?? '');
$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);

$peniagaData = null;
if ($peniagaId > 0 || !empty($userEmail)) {
    $pStmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR (email = ? AND email != '') LIMIT 1");
    if ($pStmt) {
        $pStmt->bind_param("is", $peniagaId, $userEmail);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        if ($pRes && $pRes->num_rows > 0) {
            $peniagaData = $pRes->fetch_assoc();
            if (!empty($peniagaData['email'])) $userEmail = $peniagaData['email'];
            if (!empty($peniagaData['nama'])) $userName = $peniagaData['nama'];
            if (!empty($peniagaData['username'])) $peniagaUsername = $peniagaData['username'];
            if (!empty($peniagaData['no_kp'])) $userNoKp = $peniagaData['no_kp'];
        }
        $pStmt->close();
    }
}
$cleanNoKp = preg_replace('/\D/', '', $userNoKp);
$gmail = $userEmail;
$username = $userName;


/* =========================================================
   MESSAGE
========================================================= */

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);


/* =========================================================
   GET APPLICATION
========================================================= */

$application = null;

if ($edit_id > 0) {
    $isStaffOrAdmin = (isset($_SESSION['user_peranan']) && in_array($_SESSION['user_peranan'], ['Super Admin', 'Admin', 'Staff']));
    $stmt = $conn->prepare("SELECT * FROM permohonan_bazar WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $edit_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $candidateApp = $result->fetch_assoc();
            if ($isStaffOrAdmin) {
                $application = $candidateApp;
            } else {
                $candEmail = strtolower(trim($candidateApp['gmail'] ?? ''));
                $candUser = strtolower(trim($candidateApp['username'] ?? ''));
                
                $currEmail = strtolower(trim($userEmail));
                $currUser = strtolower(trim($peniagaUsername));
                
                // Semakan pemilikan ketat berdasarkan identiti akaun (elak IDOR melalui nama/No. KP yang boleh diubah)
                $matched = false;
                if (!empty($peniagaId) && isset($candidateApp['id_peniaga']) && (int)$candidateApp['id_peniaga'] === $peniagaId) {
                    $matched = true;
                } elseif (!empty($currEmail) && ($candEmail === $currEmail || $candUser === $currEmail)) {
                    $matched = true;
                } elseif (!empty($currUser) && ($candUser === $currUser || $candEmail === $currUser)) {
                    $matched = true;
                }
                
                if ($matched) {
                    $application = $candidateApp;
                }
            }
        }
        $stmt->close();
    }
} else {
    $currEmail = trim($userEmail);
    $currUser = trim($peniagaUsername);
    $currKp = preg_replace('/\D/', '', $userNoKp);

    $stmt = $conn->prepare("
        SELECT *
        FROM permohonan_bazar
        WHERE (
            (? != '' AND (gmail = ? OR username = ?))
            OR (? != '' AND username = ?)
            OR (? != '' AND (REPLACE(no_kp, '-', '') = ? OR no_kp = ?))
        )
        ORDER BY id DESC
        LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param(
            "ssssssss",
            $currEmail, $currEmail, $currEmail,
            $currUser, $currUser,
            $currKp, $currKp, $userNoKp
        );
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $application = $result->fetch_assoc();
        }
        $stmt->close();
    }
}


/* =========================================================
   CHECK APPLICATION
========================================================= */

if (!$application) {
    ?>
    <!DOCTYPE html>
    <html lang="ms">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Permohonan Tidak Ditemui | SMART BAZAR@MUAR</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
        <style>
            body { margin: 0; padding: 0; background: #f8fafc; font-family: 'Outfit', sans-serif; }
        </style>
    </head>
    <body>
    <?php include 'header.php'; ?>
    <main class="permohonan-page" style="padding: 110px 20px 80px; min-height: 80vh; display: flex; align-items: center; justify-content: center; background: #f8fafc; font-family: 'Outfit', sans-serif;">
        <div style="max-width: 520px; width: 100%; background: #ffffff; border-radius: 18px; padding: 40px 28px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.06); border: 1px solid #e2e8f0;">
            <div style="width: 68px; height: 68px; background: #fef2f2; color: #ef4444; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 32px; margin-bottom: 20px;">
                <i class="bi bi-exclamation-triangle"></i>
            </div>
            <h2 style="font-size: 1.3rem; font-weight: 700; color: #1e293b; margin-bottom: 8px;">Permohonan Tidak Ditemui</h2>
            <p style="font-size: 0.92rem; color: #64748b; margin-bottom: 26px; line-height: 1.6;">
                <?php if ($edit_id > 0): ?>
                    Permohonan dengan ID <strong>#<?= (int)$edit_id ?></strong> tidak wujud atau anda tidak mempunyai akses ke atas rekod ini.
                <?php else: ?>
                    Tiada rekod permohonan yang aktif ditemui untuk akaun anda.
                <?php endif; ?>
            </p>
            <div style="display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;">
                <a href="sejarah.php" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; background: #00897b; color: #ffffff; font-weight: 600; font-size: 0.88rem; border-radius: 10px; text-decoration: none; transition: 0.2s;">
                    <i class="bi bi-arrow-left"></i> Sejarah Permohonan
                </a>
                <a href="dashboard.php" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; background: #f1f5f9; color: #334155; font-weight: 600; font-size: 0.88rem; border-radius: 10px; text-decoration: none; transition: 0.2s;">
                    <i class="bi bi-house-door"></i> Papan Pemuka
                </a>
            </div>
        </div>
    </main>
    <?php
    include 'footer.php';
    echo '</body></html>';
    exit;
}


/* =========================================================
   APPLICATION ID & PENIAGA DATA
========================================================= */

$applicationId =
    (int)$application['id'];

/* =========================================================
   SEMAKAN TARIKH TUTUP & KEBENARAN KEMASKINI
========================================================= */

$isClosedKemaskini = isTarikhTutupPermohonan($application['tahun_bazar'] ?? null);
$tetapanKemaskini = getTetapanPermohonanBazar($application['tahun_bazar'] ?? null);
$tarikhTutupFormatted = !empty($tetapanKemaskini['tarikh_tutup']) ? date('d/m/Y', strtotime($tetapanKemaskini['tarikh_tutup'])) . ' ' . date('h:i A', strtotime($tetapanKemaskini['masa_tutup'] ?? '23:59:59')) : '-';

// Semak tarikh & masa tamat khusus pemohon (jika ditetapkan oleh Super Admin)
$tarikhTamatKhusus = !empty($application['tarikh_tamat_kemaskini']) ? $application['tarikh_tamat_kemaskini'] : null;
$isKhususExpired = false;
$tarikhTamatKhususFormatted = '';
if ($tarikhTamatKhusus) {
    try {
        $dtKhusus = new DateTime($tarikhTamatKhusus);
        $dtSekarang = new DateTime();
        $isKhususExpired = ($dtSekarang > $dtKhusus);
        $tarikhTamatKhususFormatted = $dtKhusus->format('d/m/Y h:i A');
    } catch (Throwable $e) {}
}

$canEditApplication = false;
$updateModeReason = '';

if (!$isClosedKemaskini && $application['status'] !== 'Diluluskan') {
    // 1. Sebelum Tarikh Tutup Umum: Peniaga bebas mengemas kini maklumat dihantar selagi belum diluluskan
    $canEditApplication = true;
    $updateModeReason = 'sebelum_tarikh_tutup';
} elseif ($isClosedKemaskini && ($application['status_buka_kemaskini'] ?? '') === 'Diluluskan') {
    // 2. Selepas Tarikh Tutup: HANYA dibenarkan jika staf/admin mohon kepada Super Admin dan telah DILULUSKAN oleh Super Admin
    // Semak jika Super Admin ada tetapkan tarikh/masa tamat khusus untuk pemohon ini
    if ($tarikhTamatKhusus && $isKhususExpired) {
        $canEditApplication = false;
        $updateModeReason = 'tempoh_khusus_tamat';
    } else {
        $canEditApplication = true;
        $updateModeReason = 'kebenaran_superadmin';
    }
}

if (!$canEditApplication) {
    ?>
    <!DOCTYPE html>
    <html lang="ms">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Status Kemaskini | SMART BAZAR@MUAR</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
        <style>
            body { margin: 0; padding: 0; background: #f8fafc; font-family: 'Outfit', sans-serif; }
        </style>
    </head>
    <body>
    <?php include 'header.php'; ?>
    <main class="permohonan-page" style="padding: 110px 20px 80px; min-height: 80vh; display: flex; align-items: center; justify-content: center; background: #f8fafc; font-family: 'Outfit', sans-serif;">
        <div style="max-width: 560px; width: 100%; background: #ffffff; border-radius: 18px; padding: 40px 28px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.06); border: 1px solid #e2e8f0;">
            <?php if ($application['status'] === 'Diluluskan'): ?>
                <div style="width: 68px; height: 68px; background: #ecfdf5; color: #10b981; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 32px; margin-bottom: 20px;">
                    <i class="bi bi-patch-check-fill"></i>
                </div>
                <h2 style="font-size: 1.3rem; font-weight: 700; color: #1e293b; margin-bottom: 8px;">Permohonan Telah Diluluskan</h2>
                <p style="font-size: 0.92rem; color: #64748b; margin-bottom: 26px; line-height: 1.6;">
                    Permohonan anda bagi <strong><?= htmlspecialchars($application['lokasi_bazar']) ?></strong> telah diluluskan dan dimuktamadkan. Maklumat permohonan tidak boleh diubah lagi.
                </p>
            <?php elseif ($updateModeReason === 'tempoh_khusus_tamat'): ?>
                <div style="width: 68px; height: 68px; background: #fef2f2; color: #ef4444; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 32px; margin-bottom: 20px;">
                    <i class="bi bi-clock-history"></i>
                </div>
                <h2 style="font-size: 1.3rem; font-weight: 700; color: #1e293b; margin-bottom: 8px;">Tempoh Kemas Kini Telah Tamat</h2>
                <p style="font-size: 0.92rem; color: #64748b; margin-bottom: 26px; line-height: 1.6;">
                    Kebenaran khas kemas kini yang diberikan oleh pihak Super Admin bagi permohonan ini telah tamat pada <strong><?= $tarikhTamatKhususFormatted ?></strong>. Sebarang kemas kini tidak lagi dibenarkan.
                </p>
            <?php elseif (($application['status_buka_kemaskini'] ?? '') === 'Menunggu Kelulusan'): ?>
                <div style="width: 68px; height: 68px; background: #fffbeb; color: #f59e0b; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 32px; margin-bottom: 20px;">
                    <i class="bi bi-hourglass-split"></i>
                </div>
                <h2 style="font-size: 1.3rem; font-weight: 700; color: #1e293b; margin-bottom: 8px;">Menunggu Kelulusan Super Admin</h2>
                <p style="font-size: 0.92rem; color: #64748b; margin-bottom: 26px; line-height: 1.6;">
                    Staf MPM telah membuat permohonan kebenaran kepada pihak <strong>Super Admin</strong> untuk membuka sesi kemas kini permohonan ini selepas tarikh tutup. Anda akan dibenarkan mengemas kini permohonan sebaik sahaja permohonan diluluskan oleh Super Admin.
                </p>
            <?php else: ?>
                <div style="width: 68px; height: 68px; background: #fef2f2; color: #ef4444; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 32px; margin-bottom: 20px;">
                    <i class="bi bi-calendar-x-fill"></i>
                </div>
                <h2 style="font-size: 1.3rem; font-weight: 700; color: #1e293b; margin-bottom: 8px;">Tempoh Permohonan Telah Ditutup</h2>
                <p style="font-size: 0.92rem; color: #64748b; margin-bottom: 26px; line-height: 1.6;">
                    Tempoh permohonan Bazar Ramadan telah ditutup pada <strong><?= $tarikhTutupFormatted ?></strong>. Kemas kini maklumat atau pembetulan dokumen selepas tarikh tutup hanya dibenarkan jika staf MPM membuat permohonan dan diluluskan secara khas oleh <strong>Super Admin MPM</strong>.
                </p>
            <?php endif; ?>
            <div style="display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;">
                <a href="sejarah.php" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; background: #00897b; color: #ffffff; font-weight: 600; font-size: 0.88rem; border-radius: 10px; text-decoration: none; transition: 0.2s;">
                    <i class="bi bi-clock-history"></i> Sejarah Permohonan
                </a>
                <a href="dashboard.php" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; background: #f1f5f9; color: #334155; font-weight: 600; font-size: 0.88rem; border-radius: 10px; text-decoration: none; transition: 0.2s;">
                    <i class="bi bi-house-door"></i> Papan Pemuka
                </a>
            </div>
        </div>
    </main>
    <?php
    include 'footer.php';
    echo '</body></html>';
    exit;
}

$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);
$peniagaData = null;
if ($peniagaId > 0 || !empty($gmail)) {
    $pStmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR (email = ? AND email != '') LIMIT 1");
    if ($pStmt) {
        $pStmt->bind_param("is", $peniagaId, $gmail);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        if ($pRes && $pRes->num_rows > 0) {
            $peniagaData = $pRes->fetch_assoc();
        }
        $pStmt->close();
    }
}

$profileNama = trim($peniagaData['nama'] ?? ($application['nama_penuh'] ?? ($_SESSION['peniaga_nama'] ?? '')));
$profileNoKp = trim($peniagaData['no_kp'] ?? ($application['no_kp'] ?? ($_SESSION['peniaga_no_kp'] ?? '')));
$profileNoTel = trim($peniagaData['no_tel'] ?? ($application['no_telefon'] ?? ($_SESSION['peniaga_tel'] ?? '')));
$profileGambar = trim($peniagaData['gambar_pemohon'] ?? ($_SESSION['peniaga_gambar_pemohon'] ?? ''));


/* =========================================================
   FORM VALUES (DIKUNCI DARI PROFIL)
========================================================= */

$nama_penuh = $profileNama;
$no_kp = formatNoKp($profileNoKp);
$no_telefon = $profileNoTel;

$alamat =
    $application['alamat'] ?? '';

$lokasi_bazar =
    $application['lokasi_bazar'] ?? '';

$kategori_jualan =
    $application['kategori_jualan'] ?? '';

$jenis_kategori_jualan =
    $application['jenis_kategori_jualan'] ?? '';

$lokasi_id =
    (int)($application['lokasi_id'] ?? 0);

$pilihan_petak = $application['pilihan_petak'] ?? '1 Petak';
$selectedLokasiId = (int)$lokasi_id;

$pengakuan = false;

/* =========================================================
   MAKLUMAT DIKUNCI OLEH SUPER ADMIN (FIELD LOCKING)
========================================================= */
$maklumatDikunci = [];
if (!empty($application['maklumat_dikunci'])) {
    $decLocked = json_decode($application['maklumat_dikunci'], true);
    if (is_array($decLocked)) {
        $maklumatDikunci = $decLocked;
    }
}
$isLocked = function($key) use ($maklumatDikunci) {
    return in_array($key, $maklumatDikunci, true);
};

/* =========================================================
   CURRENT FILES
========================================================= */

// Gambar pemohon diutamakan daripada profil peniaga
$gambarPemohon = !empty($profileGambar) ? $profileGambar : ($application['gambar_pemohon'] ?? '');

$noKpPdf =
    $application['no_kp_pdf'] ?? '';

$ssmPdf =
    $application['ssm_pdf'] ?? '';

$tifoidPdf =
    $application['buku_suntikan_tifoid_pdf'] ?? '';

$foodCertificatePdf =
    $application['sijil_pengendali_makanan_pdf'] ?? '';


/* =========================================================
   RESOLVE EXISTING PDF URL
========================================================= */

$safeUsername = preg_replace(
    '/[^A-Za-z0-9_-]/',
    '_',
    trim($username)
);

$getPdfUrl = function ($filePath) use ($safeUsername) {

    if (empty($filePath)) {
        return '';
    }

    if (filter_var($filePath, FILTER_VALIDATE_URL) || strpos($filePath, 'http://') === 0 || strpos($filePath, 'https://') === 0) {
        return $filePath;
    }

    $filePath = str_replace('\\', '/', trim($filePath));
    $fileName = basename($filePath);

    // Semak nama fail yang sah
    if (
        $fileName === '' ||
        $fileName === '.' ||
        $fileName === '..'
    ) {
        return '';
    }

    $cleanPath = ltrim(str_replace(['../', './'], '', $filePath), '/');
    $docRoot = realpath(__DIR__ . '/..');

    // Senarai calon laluan fail fizikal
    $candidates = [
        'uploads/permohonan/' . $safeUsername . '/' . $fileName,
        $cleanPath,
        'uploads/permohonan/' . $fileName,
        'uploads/profil/' . $fileName
    ];

    foreach (array_unique($candidates) as $candidate) {
        if (is_file($docRoot . '/' . $candidate)) {
            return secureDocumentUrl($candidate, '../');
        }
    }

    return secureDocumentUrl($cleanPath, '../');
};

$gambarPemohonUrl = $getPdfUrl($gambarPemohon);
$noKpPdfUrl = $getPdfUrl($noKpPdf);
$ssmPdfUrl = $getPdfUrl($ssmPdf);
$tifoidPdfUrl = $getPdfUrl($tifoidPdf);
$foodCertificatePdfUrl = $getPdfUrl($foodCertificatePdf);

/* =========================================================
   LOKASI LIST
========================================================= */

$lokasiList = [];

$tahunBazarVal = !empty($application['tahun_bazar']) ? (int)$application['tahun_bazar'] : (int)date('Y');

$lokasiStmt = $conn->prepare("
    SELECT 
        l.id, 
        l.nama_lokasi, 
        COALESCE(NULLIF(pt.jumlah_petak, 0), l.bil_petak_mpm, 0) AS total_petak,
        COALESCE(p.jumlah_diluluskan, 0) AS jumlah_diluluskan
    FROM lokasi_bazar l
    LEFT JOIN petak_tahunan pt 
        ON pt.lokasi_id = l.id 
        AND pt.tahun = ?
    LEFT JOIN (
        SELECT lokasi_id, COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE status = 'Diluluskan' 
          AND tahun_bazar = ?
        GROUP BY lokasi_id
    ) p 
        ON p.lokasi_id = l.id
    WHERE l.aktif = 1
    ORDER BY l.nama_lokasi ASC
");

if ($lokasiStmt) {
    $lokasiStmt->bind_param("ii", $tahunBazarVal, $tahunBazarVal);
    $lokasiStmt->execute();
    $lokasiResult = $lokasiStmt->get_result();
    while ($row = $lokasiResult->fetch_assoc()) {
        $total = (int)$row['total_petak'];
        $diluluskan = (int)$row['jumlah_diluluskan'];
        $row['kekosongan'] = max(0, $total - $diluluskan);
        $row['total_petak'] = $total;
        $row['bil_petak_mpm'] = $total;
        $lokasiList[] = $row;
    }
    $lokasiStmt->close();
}


/* =========================================================
   SUBMIT KEMASKINI
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kunci nilai nama dan no_telefon daripada profil peniaga
    $nama_penuh = $profileNama;
    $no_telefon = $profileNoTel;

    $alamat =
        trim($_POST['alamat'] ?? '');

    // Sekatan Maklumat oleh Super Admin
    if ($isLocked('lokasi_petak')) {
        $lokasi_id = (int)($application['lokasi_id'] ?? 0);
        $pilihan_petak = $application['pilihan_petak'] ?? '1 Petak';
    } else {
        $lokasi_id = (int)($_POST['lokasi_id'] ?? 0);
        $pilihan_petak = trim($_POST['pilihan_petak'] ?? '1 Petak');
    }

    if ($isLocked('kategori_jualan')) {
        $kategori_jualan = trim($application['kategori_jualan'] ?? '');
        $jenis_kategori_jualan = trim($application['jenis_kategori_jualan'] ?? '');
    } else {
        $kategori_jualan = trim($_POST['kategori_jualan'] ?? '');
        $jenis_kategori_jualan = trim($_POST['jenis_kategori_jualan'] ?? '');
    }

    $pengakuan =
        isset($_POST['pengakuan']);


    /* =====================================================
       REQUIRED FIELD
    ===================================================== */

    $isPetakBerbakar = (stripos($pilihan_petak, 'Berbakar') !== false);
    $senaraiKategoriSah = $isPetakBerbakar ? ['Makanan Berbakar'] : ['Makanan Tidak Berbakar', 'Minuman'];

    if (isPostSizeExceeded()) {
        $errorMessage = 'Jumlah saiz fail yang dimuat naik terlalu besar dan melebihi had pelayan. Sila pastikan Salinan MyKad tidak melebihi 5MB dan dokumen lain tidak melebihi 10MB, atau mampatkan fail PDF anda sebelum menghantar semula.';
    } elseif (!verifyCsrfToken()) {
        $errorMessage = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } elseif (
        $nama_penuh === '' ||
        $alamat === '' ||
        $no_telefon === '' ||
        $lokasi_id <= 0 ||
        $kategori_jualan === '' ||
        $jenis_kategori_jualan === ''
    ) {

        $errorMessage =
            'Sila lengkapkan semua maklumat yang diperlukan.';
    } elseif (!$isLocked('lokasi_petak') && !$isLocked('kategori_jualan') && !in_array($kategori_jualan, $senaraiKategoriSah, true)) {
        $errorMessage = $isPetakBerbakar
            ? 'Bagi petak Berbakar (1 Petak), kategori jualan mestilah Makanan Berbakar sahaja.'
            : 'Bagi pilihan 1 Petak atau 2 Petak, kategori jualan hanya dibenarkan Makanan Tidak Berbakar atau Minuman sahaja.';
    } elseif (!$pengakuan) {

        $errorMessage =
            'Sila tandakan pengakuan sebelum menghantar kemaskini.';
    } else {


        /* =================================================
           GET LOCATION NAME
        ================================================= */

        $lokasi_bazar = '';

        $lokasiStmt = $conn->prepare("
            SELECT nama_lokasi
            FROM lokasi_bazar
            WHERE id = ?
              AND aktif = 1
            LIMIT 1
        ");

        if ($lokasiStmt) {

            $lokasiStmt->bind_param(
                "i",
                $lokasi_id
            );

            $lokasiStmt->execute();

            $lokasiResult =
                $lokasiStmt->get_result();

            if ($lokasiRow =
                $lokasiResult->fetch_assoc()
            ) {

                $lokasi_bazar =
                    $lokasiRow['nama_lokasi'];
            }

            $lokasiStmt->close();
        }


        /* =================================================
           VALIDATE LOCATION
        ================================================= */

        if ($lokasi_bazar === '') {

            $errorMessage =
                'Lokasi bazar yang dipilih tidak sah.';
        }




        $fileFields = [

            'no_kp_pdf' => [
                'label' => 'Salinan MyKad',
                'current' => $noKpPdf
            ],

            'ssm_pdf' => [
                'label' => 'Salinan SSM Lengkap (Hanya didaftarkan di Muar)',
                'current' => $ssmPdf
            ],

            'buku_suntikan_tifoid_pdf' => [
                'label' => 'Buku Suntikan Anti-Tifoid',
                'current' => $tifoidPdf
            ],

            'sijil_pengendali_makanan_pdf' => [
                'label' => 'Sijil Pengendali Makanan',
                'current' => $foodCertificatePdf
            ]
        ];

        // Jika dokumen dikunci oleh Super Admin, abaikan muat naik baharu
        if ($isLocked('dokumen_ic')) {
            unset($fileFields['no_kp_pdf']);
        }
        if ($isLocked('dokumen_ssm')) {
            unset($fileFields['ssm_pdf']);
        }
        if ($isLocked('dokumen_suntikan')) {
            unset($fileFields['buku_suntikan_tifoid_pdf']);
        }
        if ($isLocked('dokumen_sijil')) {
            unset($fileFields['sijil_pengendali_makanan_pdf']);
        }


        /* =================================================
           UPLOAD DIRECTORY
        ================================================= */

        $safeUsername = preg_replace(
            '/[^A-Za-z0-9_\-]/',
            '_',
            $username
        );

        $uploadDir =
            __DIR__ . '/../uploads/permohonan/' .
            $safeUsername . '/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        /* =================================================
           FILE VALIDATION
        ================================================= */

        if ($errorMessage === '') {

            foreach ($fileFields as $field => $fileInfo) {

                /*
                 * Jika user tidak upload file baru,
                 * terus guna file lama.
                 */

                if (
                    !isset($_FILES[$field]) ||
                    $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
                ) {

                    continue;
                }


                $isImage = ($field === 'gambar_pemohon');
                $currentMax = ($isImage || $field === 'no_kp_pdf') ? (5 * 1024 * 1024) : (10 * 1024 * 1024);
                $limitText = ($isImage || $field === 'no_kp_pdf') ? '5MB' : '10MB';

                /*
                 * Upload error
                 */

                if (
                    $_FILES[$field]['error']
                    !== UPLOAD_ERR_OK
                ) {

                    $errorMessage = getUploadErrorMessage(
                        (int)$_FILES[$field]['error'],
                        $fileInfo['label'],
                        $limitText
                    );

                    break;
                }


                $file =
                    $_FILES[$field];


                /*
                 * File size
                 */

                if ($file['size'] > $currentMax) {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' tidak boleh melebihi ' . $limitText . '.';

                    break;
                }


                /*
                 * Extension & MIME Type
                 */

                $extension =
                    strtolower(
                        pathinfo(
                            $file['name'],
                            PATHINFO_EXTENSION
                        )
                    );

                if ($isImage) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);

                    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $errorMessage = $fileInfo['label'] . ' mestilah dalam format JPG, JPEG, PNG atau WEBP.';
                        break;
                    }
                    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        $errorMessage = $fileInfo['label'] . ' mestilah fail imej yang sah (JPG, PNG atau WEBP).';
                        break;
                    }
                } else {
                    if (!isValidPdfUpload($file['tmp_name'], $file['name'])) {
                        $errorMessage = $fileInfo['label'] . ' mestilah fail PDF yang sah. Pastikan fail bukan gambar biasa yang ditukar nama kepada .pdf.';
                        break;
                    }
                }
            }
        }


        /* =================================================
           MOVE NEW FILES
        ================================================= */

        if ($errorMessage === '') {

            foreach ($fileFields as $field => $fileInfo) {

                /*
                 * Tiada file baru.
                 * Kekalkan file lama.
                 */

                if (
                    !isset($_FILES[$field]) ||
                    $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
                ) {

                    continue;
                }


                $file =
                    $_FILES[$field];


                /*
                 * Safe original filename
                 */

                $safeFileName =
                    preg_replace(
                        '/[^A-Za-z0-9_\-]/',
                        '_',
                        pathinfo(
                            $file['name'],
                            PATHINFO_FILENAME
                        )
                    );


                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if ($field !== 'gambar_pemohon' && $extension === '') {
                    $extension = 'pdf';
                }

                /*
                 * Generate unique filename
                 */

                $newFileName =
                    date('Ymd_His') .
                    '_' .
                    uniqid() .
                    '_' .
                    $safeFileName .
                    '.' . $extension;


                $targetPath =
                    $uploadDir .
                    $newFileName;


                /*
                 * Move file
                 */

                if (
                    !move_uploaded_file(
                        $file['tmp_name'],
                        $targetPath
                    )
                ) {

                    $errorMessage =
                        $fileInfo['label'] .
                        ' gagal dimuat naik.';

                    break;
                }


                /*
                 * Database path
                 */

                $relativePath =
                    '../uploads/permohonan/' .
                    $safeUsername .
                    '/' .
                    $newFileName;


                /*
                 * Replace only uploaded file
                 */

                switch ($field) {

                    case 'gambar_pemohon':
                        $gambarPemohon = $relativePath;
                        break;

                    case 'no_kp_pdf':
                        $noKpPdf = $relativePath;
                        break;

                    case 'ssm_pdf':
                        $ssmPdf = $relativePath;
                        break;

                    case 'buku_suntikan_tifoid_pdf':
                        $tifoidPdf = $relativePath;
                        break;

                    case 'sijil_pengendali_makanan_pdf':
                        $foodCertificatePdf = $relativePath;
                        break;
                }
            }
        }


        /* =================================================
           UPDATE DATABASE
        ================================================= */

        if ($errorMessage === '') {

            // Sentiasa sinkronkan gambar pemohon dengan gambar profil peniaga terkini
            if (!empty($profileGambar)) {
                $gambarPemohon = $profileGambar;
            }

            $sql = "

                UPDATE permohonan_bazar

                SET

                    gambar_pemohon = ?,
                    no_kp_pdf = ?,
                    ssm_pdf = ?,

                    buku_suntikan_tifoid_pdf = ?,
                    sijil_pengendali_makanan_pdf = ?,

                    nama_penuh = ?,
                    alamat = ?,
                    no_telefon = ?,

                    lokasi_bazar = ?,
                    pilihan_petak = ?,
                    lokasi_id = ?,
                    kategori_jualan = ?,
                    jenis_kategori_jualan = ?,

                    pengakuan = ?,
                    tarikh_kemaskini = NOW(),
                    status = 'Menunggu Semakan',
                    status_buka_kemaskini = CASE
                        WHEN mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Diluluskan' THEN 'Telah Dikemaskini'
                        ELSE status_buka_kemaskini
                    END

                WHERE id = ?

                LIMIT 1
            ";

            $stmt =
                $conn->prepare($sql);

            if (!$stmt) {
                $errorMessage = safeErrorMessage('Ralat pangkalan data. Sila cuba semula.', $conn->error);
            } else {

                $pengakuanValue = 1;

                $stmt->bind_param(
                    "ssssssssssissii",

                    $gambarPemohon,
                    $noKpPdf,
                    $ssmPdf,

                    $tifoidPdf,
                    $foodCertificatePdf,

                    $nama_penuh,
                    $alamat,
                    $no_telefon,

                    $lokasi_bazar,
                    $pilihan_petak,
                    $lokasi_id,
                    $kategori_jualan,
                    $jenis_kategori_jualan,

                    $pengakuanValue,
                    $applicationId
                );


                if ($stmt->execute()) {

                    if ($stmt->affected_rows >= 0) {

                        /*
                         * Email selepas berjaya kemaskini
                         */

                        require_once __DIR__ . '/../api/email_function.php';


                        if (function_exists(
                            'sendKemaskiniEmail'
                        )) {

                            sendKemaskiniEmail(
                                $gmail,
                                $nama_penuh
                            );
                        }


                        $stmt->close();


                        $_SESSION['success'] =

                            'Kemaskini permohonan anda telah berjaya dihantar. Sebarang makluman lanjut mengenai permohonan akan dimaklumkan melalui e-mel. Sila pastikan alamat e-mel anda sentiasa aktif dan semak peti masuk serta folder spam/junk.';


                        header(
                            'Location: sejarah.php'
                        );

                        exit;
                    } else {

                        $errorMessage =
                            'Kemaskini permohonan gagal dihantar.';
                    }
                } else {
                    $errorMessage = safeErrorMessage('Kemaskini permohonan gagal dihantar. Sila cuba semula.', $stmt->error);
                }


                $stmt->close();
            }
        }
    }
}


/* =========================================================
   HTML HEAD & BODY (BORANG KEMASKINI)
========================================================= */

?>
<!DOCTYPE html>
<html lang="ms">
<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <title>
        Kemaskini Permohonan Bazar Ramadan |
        Majlis Perbandaran Muar
    </title>


    <meta
        name="description"
        content="Kemaskini Permohonan Bazar Ramadan Majlis Perbandaran Muar.">


    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }


        html {
            scroll-behavior: smooth;
        }


        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #263238;
            background: #ffffff;
            line-height: 1.6;
        }


        a {
            text-decoration: none;
            color: inherit;
        }


        img {
            max-width: 100%;
            display: block;
        }


        .permohonan-page {

            padding: 140px 6% 80px;

            background: #f1f5f4;

            min-height: 100vh;
        }


        .permohonan-container {

            max-width: 1100px;

            margin: auto;
        }


        .permohonan-header {

            text-align: center;

            margin-bottom: 45px;
        }


        .permohonan-header h1 {

            margin: 0 0 12px;

            color: #263746;

            font-size: 40px;

            line-height: 1.2;
        }


        .permohonan-header p {

            margin: 0;

            color: #687477;

            font-size: 15px;

            line-height: 1.7;
        }


        .form-alert {

            max-width: 900px;

            margin: 0 auto 25px;

            padding: 14px 18px;

            border-radius: 10px;

            font-size: 14px;
        }


        .form-alert.success {

            background: #eaf7f2;

            color: #167a68;

            border: 1px solid #cce9df;

            padding: 18px 20px;

            border-radius: 12px;

            line-height: 1.7;
        }


        .form-alert.error {

            background: #fff1f1;

            color: #b42318;

            border: 1px solid #f0c7c7;
        }


        .form-card {

            background: #ffffff;

            border: 1px solid #e3ebe9;

            border-radius: 18px;

            padding: 35px;

            margin-bottom: 25px;

            box-shadow:
                0 5px 20px rgba(0, 0, 0, 0.03);
        }


        .form-section-title {

            display: flex;

            align-items: center;

            gap: 10px;

            margin-bottom: 25px;

            padding-bottom: 14px;

            border-bottom: 1px solid #edf1f0;
        }


        .form-section-title span {

            display: flex;

            align-items: center;

            justify-content: center;

            width: 34px;

            height: 34px;

            border-radius: 50%;

            background: #eaf7f2;

            color: #168c83;

            font-size: 14px;

            font-weight: 700;
        }


        .form-section-title h2 {

            margin: 0;

            color: #263746;

            font-size: 20px;
        }


        .form-grid {

            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 20px;
        }


        .form-group {

            display: flex;

            flex-direction: column;
        }


        .form-group.full {

            grid-column: 1 / -1;
        }


        .form-group label {

            margin-bottom: 7px;

            color: #263746;

            font-size: 14px;

            font-weight: 600;
        }


        .required {

            color: #d9534f;
        }


        .form-group input,
        .form-group textarea,
        .form-group select {

            width: 100%;

            box-sizing: border-box;

            padding: 12px 13px;

            border: 1px solid #d8e2df;

            border-radius: 8px;

            background: #ffffff;

            color: #263746;

            font-family: inherit;

            font-size: 14px;

            outline: none;

            transition: 0.2s ease;
        }


        .form-group textarea {

            min-height: 110px;

            resize: vertical;
        }


        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {

            border-color: #168c83;

            box-shadow:
                0 0 0 3px rgba(22,
                    140,
                    131,
                    0.08);
        }


        .form-help {

            margin-top: 6px;

            color: #8a9597;

            font-size: 12px;

            line-height: 1.5;
        }



        .file-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            width: 100%;
            min-width: 0;
        }

        .file-list>.form-group {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
        }


        .file-group {

            padding: 18px;

            background: #f5f8f7;

            border: 1px solid #e3ebe9;

            border-radius: 10px;
        }


        .file-group label {

            display: block;

            margin-bottom: 9px;

            color: #263746;

            font-size: 14px;

            font-weight: 600;
        }


        .file-group input[type="file"] {

            width: 100%;

            box-sizing: border-box;

            padding: 9px;

            background: #ffffff;

            border: 1px solid #d8e2df;

            border-radius: 7px;

            font-size: 12px;
        }



        .file-note {

            margin-top: 7px;

            color: #7b8789;

            font-size: 11px;

            line-height: 1.5;
        }


        .current-file {

            display: flex;

            align-items: center;

            gap: 7px;

            margin-bottom: 10px;

            padding: 8px 10px;

            background: #eaf7f2;

            border: 1px solid #cce9df;

            border-radius: 7px;

            color: #167a68;

            font-size: 12px;
        }


        .current-file i {

            font-size: 14px;
        }


        .declaration {

            padding: 18px;

            background: #f5f8f7;

            border: 1px solid #e3ebe9;

            border-radius: 10px;
        }


        .declaration label {

            display: flex;

            align-items: flex-start;

            gap: 10px;

            cursor: pointer;

            color: #4f5d60;

            font-size: 14px;

            line-height: 1.7;
        }


        .declaration input {

            width: 18px;

            height: 18px;

            margin-top: 3px;

            accent-color: #168c83;
        }


        .submit-area {

            text-align: center;

            margin-top: 30px;
        }


        .submit-button {

            display: inline-flex;

            align-items: center;

            justify-content: center;

            gap: 9px;

            padding: 13px 28px;

            border: none;

            border-radius: 8px;

            background: #168c83;

            color: #ffffff;

            font-family: inherit;

            font-size: 14px;

            font-weight: 600;

            cursor: pointer;

            transition: 0.25s ease;
        }


        .submit-button:hover {

            background: #11756d;

            transform: translateY(-2px);
        }


        .submit-note {

            margin-top: 12px;

            color: #8a9597;

            font-size: 12px;
        }


        @media (max-width: 768px) {

            .permohonan-page {

                padding: 120px 5% 60px;
            }


            .permohonan-header h1 {

                font-size: 30px;
            }


            .form-card {

                padding: 22px;
            }


            .form-grid,
            .file-list {

                grid-template-columns: 1fr;
            }


            .form-group.full {

                grid-column: auto;
            }
        }


        .breadcrumb-container {

            max-width: 1200px;

            margin: 0 auto;

            padding: 30px 20px 20px;
        }


        .breadcrumb {

            display: flex;

            align-items: center;

            gap: 12px;

            font-size: 17px;

            flex-wrap: wrap;
        }


        .breadcrumb-title {

            font-size: 18px;

            font-weight: 600;

            color: #263238;
        }


        .breadcrumb a {

            color: #168c7a;

            text-decoration: none;

            font-weight: 500;
        }


        .breadcrumb a:hover {

            text-decoration: underline;
        }


        .breadcrumb>span:not(.breadcrumb-title):not(.current) {

            color: #999;
        }


        .breadcrumb .current {

            color: #555;

            font-weight: 500;
        }




        .uploaded-pdf-link {
            display: flex;
            align-items: center;
            gap: 10px;

            width: 100%;
            max-width: 100%;
            min-width: 0;
            height: 65px;
            padding: 10px 12px;
            margin-bottom: 10px;

            box-sizing: border-box;
            overflow: hidden;

            background: #eaf7f2;
            border: 1px solid #cce9df;
            border-radius: 8px;

            color: #167a68;
            text-decoration: none;
            transition: background 0.2s ease;
        }

        .uploaded-pdf-link:hover {
            background: #ddf1e9;
            color: #11756d;
        }

        .uploaded-pdf-link>i:first-child {
            flex: 0 0 24px;
            font-size: 24px;
        }

        .uploaded-pdf-info {
            display: flex;
            flex-direction: column;

            flex: 1 1 0;
            width: 0;
            min-width: 0;
            overflow: hidden;
        }

        .uploaded-pdf-info strong {
            display: block;
            max-width: 100%;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;

            font-size: 12px;
            font-weight: 600;
            line-height: 1.5;
        }

        .uploaded-pdf-name {
            display: block;
            width: 100%;
            max-width: 100%;
            min-width: 0;

            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;

            font-size: 12px;
            line-height: 1.5;
        }

        .uploaded-pdf-open {
            flex: 0 0 15px;
            font-size: 15px;
            text-align: right;
        }


        /* =========================================================
   NOTIS KEMAS KINI DOKUMEN
========================================================= */

        .document-notice {
            display: flex;
            align-items: flex-start;
            gap: 12px;

            padding: 15px 18px;
            margin-bottom: 22px;

            background: #f0f9f7;
            border: 1px solid #cce9e1;
            border-left: 4px solid #299b80;
            border-radius: 10px;

            color: #355f55;
            font-size: 14px;
            line-height: 1.7;
        }

        .document-notice i {
            color: #299b80;
            font-size: 18px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .document-notice strong {
            display: block;
            margin-bottom: 3px;
            color: #236b59;
            font-size: 14px;
        }

        .document-notice p {
            margin: 0;
        }
    </style>


</head>
<body>
    <?php include 'header.php'; ?>
    <main class="permohonan-page">


    <div class="permohonan-container">


        <!-- =================================================
             PAGE HEADER
        ================================================== -->

        <div class="permohonan-header">

            <h1>
                Kemaskini Permohonan Bazar Ramadan <?= !empty($application['tahun_bazar']) ? htmlspecialchars($application['tahun_bazar']) : date('Y') ?>
            </h1>


            <p>
                Sila kemas kini maklumat dan dokumen yang
                diperlukan sebelum menghantar semula
                permohonan anda.
            </p>

        </div>


        <!-- =================================================
             SUCCESS MESSAGE
        ================================================== -->

        <?php if ($successMessage): ?>

            <div class="form-alert success">

                <i class="bi bi-check-circle-fill"></i>

                <?php
                echo htmlspecialchars(
                    $successMessage
                );
                ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

        <?php if ($errorMessage): ?>

            <div class="form-alert error">

                <i class="bi bi-exclamation-circle-fill"></i>

                <?php
                echo htmlspecialchars(
                    $errorMessage
                );
                ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             FORM
        ================================================== -->

        <form
            method="POST"
            action="kemaskini.php?id=<?= (int)$applicationId ?>"
            enctype="multipart/form-data"
            autocomplete="off">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int)$applicationId ?>">

            <!-- BANNER NOTIFIKASI KEBENARAN KEMASKINI -->
            <?php if ($updateModeReason === 'kebenaran_superadmin'): ?>
                <div style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border: 1.5px solid #f59e0b; border-radius: 14px; padding: 18px 22px; margin-bottom: 24px; box-shadow: 0 4px 15px rgba(245, 158, 11, 0.12);">
                    <div style="display: flex; align-items: flex-start; gap: 14px;">
                        <div style="width: 44px; height: 44px; border-radius: 10px; background: #f59e0b; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);">
                            <i class="bi bi-shield-check"></i>
                        </div>
                        <div style="flex: 1;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                <span style="background: #b45309; color: #ffffff; font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 2px 8px; border-radius: 6px; letter-spacing: 0.5px;">Kebenaran Khas Diluluskan</span>
                                <span style="font-size: 12.5px; color: #78350f; font-weight: 600;">Oleh: <?= htmlspecialchars($application['diluluskan_oleh_superadmin'] ?? 'Super Admin MPM') ?></span>
                            </div>
                            <h3 style="font-size: 15px; font-weight: 700; color: #78350f; margin: 0 0 6px;">Akses Kemas Kini Dibuka Semula Selepas Tarikh Tutup</h3>
                            <p style="font-size: 13px; color: #92400e; margin: 0 0 10px; line-height: 1.5;">
                                Pihak staf MPM telah memohon dan Super Admin telah meluluskan pembukaan borang kemaskini ini untuk anda membuat pembetulan dokumen atau maklumat yang diperlukan.
                            </p>
                            <?php if (!empty($tarikhTamatKhususFormatted)): ?>
                                <div style="background: #ffffff; border-radius: 8px; padding: 10px 14px; border-left: 4px solid #ef4444; font-size: 13px; color: #991b1b; margin-top: 6px; margin-bottom: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                    <strong><i class="bi bi-alarm-fill me-1 text-danger"></i> Tempoh Akhir Kemas Kini:</strong>
                                    Sila hantar kemas kini permohonan anda sebelum <span class="badge bg-danger text-white px-2 py-1 ms-1" style="font-size: 12px;"><?= $tarikhTamatKhususFormatted ?></span>. Selepas tarikh dan masa ini, borang akan dikunci semula secara automatik.
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($application['sebab_mohon_kemaskini'])): ?>
                                <div style="background: #ffffff; border-radius: 8px; padding: 10px 14px; border-left: 4px solid #f59e0b; font-size: 12.5px; color: #451a03; margin-top: 6px;">
                                    <strong><i class="bi bi-chat-quote-fill me-1 text-warning"></i> Catatan Staf:</strong> <?= nl2br(htmlspecialchars($application['sebab_mohon_kemaskini'])) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($application['catatan_superadmin'])): ?>
                                <div style="background: #ffffff; border-radius: 8px; padding: 10px 14px; border-left: 4px solid #10b981; font-size: 12.5px; color: #064e3b; margin-top: 6px;">
                                    <strong><i class="bi bi-check-circle-fill me-1 text-success"></i> Catatan Super Admin:</strong> <?= nl2br(htmlspecialchars($application['catatan_superadmin'])) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($maklumatDikunci)): ?>
                                <div style="background: #fef2f2; border: 1.5px solid #fecaca; border-radius: 8px; padding: 12px 14px; margin-top: 10px; font-size: 12.5px; color: #991b1b;">
                                    <div class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-1 text-danger"></i> Perhatian — Sebahagian Maklumat Dikunci oleh Pentadbir:</div>
                                    <div style="color: #b91c1c; line-height: 1.5;">
                                        Pihak Majlis telah menetapkan bahawa bahagian berikut <strong>dikunci dan tidak dibenarkan untuk diubah</strong>:
                                        <div class="mt-1 d-flex flex-wrap gap-1">
                                        <?php 
                                            $kLabels = [
                                                'lokasi_petak' => 'Lokasi Bazar & Petak',
                                                'kategori_jualan' => 'Kategori & Jenis Jualan',
                                                'dokumen_ic' => 'Kad Pengenalan',
                                                'dokumen_suntikan' => 'Suntikan Tifoid',
                                                'dokumen_sijil' => 'Sijil Pengendali Makanan',
                                                'dokumen_ssm' => 'SSM / Lesen',
                                                'gambar_pemohon' => 'Gambar Pemohon'
                                            ];
                                            foreach ($maklumatDikunci as $lkVal):
                                        ?>
                                            <span style="background: #fee2e2; border: 1px solid #fca5a5; padding: 2px 8px; border-radius: 4px; font-weight: 600; font-size: 11.5px;">
                                                <i class="bi bi-lock-fill"></i> <?= htmlspecialchars($kLabels[$lkVal] ?? $lkVal) ?>
                                            </span>
                                        <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php elseif ($updateModeReason === 'sebelum_tarikh_tutup'): ?>
                <div style="background: linear-gradient(135deg, #f0fdfa 0%, #e6f4f2 100%); border: 1.5px solid #00897b; border-radius: 14px; padding: 16px 20px; margin-bottom: 24px; box-shadow: 0 4px 15px rgba(0, 137, 123, 0.08);">
                    <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                        <div style="width: 42px; height: 42px; border-radius: 10px; background: #00897b; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <div style="flex: 1; min-width: 250px;">
                            <h3 style="font-size: 14.5px; font-weight: 700; color: #00695c; margin: 0 0 3px;">Kemas Kini Maklumat Sebelum Tarikh Tutup</h3>
                            <p style="font-size: 12.5px; color: #0f766e; margin: 0; line-height: 1.45;">
                                Anda dibenarkan mengemas kini maklumat dan memuat naik semula dokumen permohonan anda sehingga tarikh tutup pada <strong><?= htmlspecialchars($tarikhTutupFormatted) ?></strong>.
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- =================================================
                 01 PERSONAL INFORMATION
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        01
                    </span>


                    <h2>
                        Maklumat Pemohon
                    </h2>

                </div>

                <!-- Banner Info Maklumat Dikunci Dari Profil -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; color: #475569;">
                        <i class="bi bi-lock-fill" style="font-size: 17px; color: #0f766e;"></i>
                        <span>Maklumat nama, No. Kad Pengenalan, No. telefon, dan Gambar Pemohon diambil secara automatik daripada profil akaun anda dan dikunci. Sekiranya terdapat kesilapan, sila kemaskini di <b>Profil Saya</b>.</span>
                    </div>
                    <a href="profil.php" style="font-size: 12.5px; font-weight: 700; color: #0f766e; text-decoration: underline; display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;">
                        <i class="bi bi-pencil-square"></i> Kemaskini di Profil
                    </a>
                </div>

                <!-- Gambar Pemohon dari Profil -->
                <?php $isPicLocked = $isLocked('gambar_pemohon') || !empty($gambarPemohonUrl); ?>
                <div style="background: <?= $isPicLocked ? '#f1f5f9' : '#ffffff' ?>; border: 1.5px solid <?= $isPicLocked ? '#cbd5e1' : '#e2e8f0' ?>; border-radius: 10px; padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; <?= $isPicLocked ? 'cursor: not-allowed;' : '' ?>">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <?php if (!empty($gambarPemohonUrl)): ?>
                            <img src="<?php echo htmlspecialchars($gambarPemohonUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Gambar Pemohon" style="width: 58px; height: 58px; border-radius: 10px; object-fit: cover; border: 2px solid <?= $isPicLocked ? '#cbd5e1' : '#0f766e' ?>;">
                        <?php else: ?>
                            <div style="width: 58px; height: 58px; border-radius: 10px; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; border: 1.5px dashed #f87171;">
                                <i class="bi bi-camera-slash"></i>
                            </div>
                        <?php endif; ?>
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="fw-bold text-dark" style="font-size: 14px;">Gambar Pemohon</span>
                                <?php if ($isLocked('gambar_pemohon')): ?>
                                    <span class="badge bg-danger text-white ms-2" style="font-size: 11px;">
                                        <i class="bi bi-lock-fill me-1"></i> Dikunci oleh Pentadbir
                                    </span>
                                <?php elseif (!empty($gambarPemohonUrl)): ?>
                                    <span class="badge" style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 3px 8px; border-radius: 4px; border: 1px solid #cbd5e1;">
                                        <i class="bi bi-lock-fill me-1"></i> Terkunci dari Profil
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-0.5 rounded-pill" style="font-size: 11px;">
                                        <i class="bi bi-exclamation-circle-fill me-1"></i> Belum Dimuat Naik
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted" style="font-size: 12.5px;">
                                <?php if (!empty($gambarPemohonUrl)): ?>
                                    Gambar wajah pemohon diambil secara automatik daripada profil akaun anda dan dikunci.
                                <?php else: ?>
                                    <span class="text-danger fw-semibold">Sila muat naik gambar wajah pemohon di profil akaun anda.</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ($isPicLocked): ?>
                        <button type="button" class="btn btn-sm fw-semibold" disabled style="font-size: 12px; border-radius: 7px; background-color: #e2e8f0; color: #64748b; border: 1px solid #cbd5e1; cursor: not-allowed; pointer-events: none;" title="Gambar pemohon dikunci">
                            <i class="bi bi-lock-fill me-1"></i> Terkunci
                        </button>
                    <?php else: ?>
                        <a href="profil.php" class="btn btn-sm btn-outline-danger fw-semibold" style="font-size: 12px; border-radius: 7px;">
                            <i class="bi bi-camera me-1"></i> Muat Naik Gambar
                        </a>
                    <?php endif; ?>
                </div>

                <div class="form-grid">

                    <div class="form-group">
                        <label style="display: flex; align-items: center; justify-content: space-between;">
                            <span>Nama Penuh <span class="required">*</span></span>
                            <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                        </label>
                        <input
                            type="text"
                            name="nama_penuh"
                            class="locked-profile-field"
                            value="<?php echo htmlspecialchars($nama_penuh); ?>"
                            readonly
                            style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                            title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya.">
                        <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                            <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                        </span>
                    </div>

                    <?php if (!empty($no_kp)): ?>
                    <div class="form-group">
                        <label style="display: flex; align-items: center; justify-content: space-between;">
                            <span>No. Kad Pengenalan <span class="required">*</span></span>
                            <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                        </label>
                        <input
                            type="text"
                            name="no_kp"
                            class="locked-profile-field"
                            value="<?php echo htmlspecialchars($no_kp); ?>"
                            readonly
                            style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                            title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya.">
                        <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                            <i class="bi bi-info-circle"></i> Diambil dari profil akaun (12 digit nombor). <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                        </span>
                    </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label style="display: flex; align-items: center; justify-content: space-between;">
                            <span>No. Telefon <span class="required">*</span></span>
                            <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                        </label>
                        <input
                            type="tel"
                            name="no_telefon"
                            class="locked-profile-field"
                            value="<?php echo htmlspecialchars($no_telefon); ?>"
                            placeholder="Contoh: 0123456789"
                            readonly
                            style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                            title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya.">
                        <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                            <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                        </span>
                    </div>


                    <div class="form-group full">

                        <label>

                            Alamat

                            <span class="required">
                                *
                            </span>

                        </label>


                        <textarea
                            name="alamat"
                            required><?php
                                        echo htmlspecialchars(
                                            $alamat
                                        );
                                        ?></textarea>

                    </div>

                </div>

            </div>


            <!-- =================================================
                 02 DOCUMENTS
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        02
                    </span>


                    <h2>
                        Dokumen Sokongan
                    </h2>

                </div>



                <div class="document-notice">
                    <i class="bi bi-info-circle-fill"></i>

                    <div>
                        <strong>Makluman Kemaskini Dokumen</strong>
                        <p>
                            Anda tidak perlu memuat naik semula semua dokumen.
                            Sila muat naik semula dokumen yang perlu diperbetulkan
                            sahaja. Dokumen lain yang tidak perlu dikemas kini
                            boleh dikekalkan.
                        </p>
                    </div>
                </div>



                <div class="file-list">

                    <!-- MYKAD -->
                    <div class="form-group">

                        <label for="no_kp_pdf">
                            Salinan MyKad
                            <?php if ($isLocked('dokumen_ic')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>
                        </label>

                        <?php if (!empty($noKpPdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($noKpPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($noKpPdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">

                            <input
                                type="file"
                                id="no_kp_pdf"
                                name="no_kp_pdf"
                                accept=".pdf,application/pdf,application/x-pdf"
                                <?php echo $isLocked('dokumen_ic') ? 'disabled' : ''; ?>>
                        </div>

                        <div class="file-note" style="font-size: 11px; color: #64748b; margin-top: 5px;">
                            PDF sahaja, maksimum 5MB.
                        </div>

                    </div>


                    <!-- SSM -->
                    <div class="form-group">

                        <label for="ssm_pdf">
                            SSM (Hanya didaftarkan di Muar)
                            <?php if ($isLocked('dokumen_ssm')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>
                        </label>

                        <?php if (!empty($ssmPdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($ssmPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($ssmPdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">


                            <input
                                type="file"
                                id="ssm_pdf"
                                name="ssm_pdf"
                                accept=".pdf,application/pdf,application/x-pdf"
                                <?php echo $isLocked('dokumen_ssm') ? 'disabled' : ''; ?>>
                        </div>

                    </div>


                    <!-- TIFOID -->
                    <div class="form-group">

                        <label for="buku_suntikan_tifoid_pdf">
                            Buku Suntikan Anti-Tifoid
                            <?php if ($isLocked('dokumen_suntikan')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>
                        </label>

                        <?php if (!empty($tifoidPdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($tifoidPdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($tifoidPdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">

                            <input
                                type="file"
                                id="buku_suntikan_tifoid_pdf"
                                name="buku_suntikan_tifoid_pdf"
                                accept=".pdf,application/pdf,application/x-pdf"
                                <?php echo $isLocked('dokumen_suntikan') ? 'disabled' : ''; ?>>
                        </div>

                    </div>


                    <!-- SIJIL PENGENDALI MAKANAN -->
                    <div class="form-group">

                        <label for="sijil_pengendali_makanan_pdf">
                            Sijil Pengendali Makanan
                            <?php if ($isLocked('dokumen_sijil')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>
                        </label>

                        <?php if (!empty($foodCertificatePdf)): ?>
                            <a
                                href="<?php echo htmlspecialchars($foodCertificatePdfUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                rel="noopener noreferrer"
                                class="uploaded-pdf-link"
                                title="Klik untuk melihat dokumen PDF">

                                <i class="bi bi-file-earmark-pdf"></i>

                                <span class="uploaded-pdf-info">
                                    <strong>Fail telah dimuat naik</strong>
                                    <span class="uploaded-pdf-name">
                                        <?php echo htmlspecialchars(basename($foodCertificatePdf)); ?>
                                    </span>
                                </span>

                                <i class="bi bi-box-arrow-up-right uploaded-pdf-open"></i>
                            </a>
                        <?php endif; ?>

                        <div class="custom-file-input">

                            <input
                                type="file"
                                id="sijil_pengendali_makanan_pdf"
                                name="sijil_pengendali_makanan_pdf"
                                accept=".pdf,application/pdf,application/x-pdf"
                                <?php echo $isLocked('dokumen_sijil') ? 'disabled' : ''; ?>>
                        </div>

                    </div>

                </div>



            </div>


            <!-- =================================================
                 03 BAZAR INFORMATION
            ================================================== -->

            <div class="form-card">

                <div class="form-section-title">

                    <span>
                        03
                    </span>


                    <h2>
                        Maklumat Bazar
                    </h2>

                </div>


                <div class="form-grid">


                    <!-- LOCATION -->

                    <div class="form-group full">

                        <label for="lokasi_id">
                            Lokasi Bazar
                            <span class="required">*</span>
                            <?php if ($isLocked('lokasi_petak')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>
                        </label>

                        <?php if ($isLocked('lokasi_petak')): ?>
                            <input type="hidden" name="lokasi_id" value="<?php echo $selectedLokasiId; ?>">
                        <?php endif; ?>

                        <select name="lokasi_id" id="lokasi_id" <?php echo $isLocked('lokasi_petak') ? 'disabled' : 'required'; ?> onchange="updatePilihanPetak()">
                            <option value="">-- Sila Pilih Lokasi Bazar --</option>
                            <?php 
                            foreach ($lokasiList as $lokasi): 
                                $cleanName = $lokasi['nama_lokasi'];
                                $isDewan = (stripos($cleanName, 'Dewan Jubli Intan') !== false);
                                $isPagoh = (stripos($cleanName, 'Pagoh Jaya') !== false);
                                $has2Petak = ($isDewan || $isPagoh) ? '1' : '0';
                                $valId = (int)$lokasi['id'];
                                $isSelected = ($selectedLokasiId === $valId);
                            ?>
                                <option
                                    value="<?php echo $valId; ?>"
                                    data-has-2petak="<?php echo $has2Petak; ?>"
                                    data-nama="<?php echo htmlspecialchars($cleanName); ?>"
                                    <?php echo $isSelected ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cleanName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <div class="form-help">
                            <?php echo $isLocked('lokasi_petak') ? 'Lokasi bazar ini telah dikunci oleh pihak Majlis dan tidak boleh ditukar.' : 'Pilih lokasi bazar yang ingin dipohon.'; ?>
                        </div>

                    </div>

                    <div class="form-group">
                        <label for="pilihan_petak">
                            Pilihan Petak
                            <span class="required">*</span>
                            <?php if ($isLocked('lokasi_petak')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>
                            <span id="petakBadge" class="badge bg-primary-subtle text-primary border border-primary ms-1" style="font-size:0.75rem; font-weight:600; padding:2px 8px; border-radius:6px; display:none;"></span>
                        </label>

                        <?php if ($isLocked('lokasi_petak')): ?>
                            <input type="hidden" name="pilihan_petak" value="<?php echo htmlspecialchars($pilihan_petak); ?>">
                        <?php endif; ?>

                        <select name="pilihan_petak" id="pilihan_petak" <?php echo $isLocked('lokasi_petak') ? 'disabled' : 'required'; ?> onchange="handlePetakSelectionChange()">
                            <option value="">-- Sila Pilih Lokasi Terlebih Dahulu --</option>
                        </select>

                        <div class="form-help" id="helpPilihanPetak">
                            <?php echo $isLocked('lokasi_petak') ? 'Saiz petak ini telah dikunci oleh pihak Majlis.' : 'Pilih jenis atau saiz petak jualan.'; ?>
                        </div>

                    </div>


                    <!-- CATEGORY -->

                    <div class="form-group">

                        <label>

                            Kategori Jualan

                            <span class="required">
                                *
                            </span>
                            <?php if ($isLocked('kategori_jualan')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>

                        </label>

                        <?php if ($isLocked('kategori_jualan')): ?>
                            <input type="hidden" name="kategori_jualan" value="<?php echo htmlspecialchars($kategori_jualan); ?>">
                        <?php endif; ?>

                        <select
                            name="kategori_jualan"
                            id="kategori_jualan"
                            <?php echo $isLocked('kategori_jualan') ? 'disabled' : 'required'; ?>>


                            <option value="">
                                -- Sila Pilih --
                            </option>


                            <option
                                value="Makanan Berbakar"
                                <?php
                                echo (
                                    $kategori_jualan
                                    ===
                                    'Makanan Berbakar'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>

                                Makanan Berbakar

                            </option>


                            <option
                                value="Makanan Tidak Berbakar"
                                <?php
                                echo (
                                    $kategori_jualan
                                    ===
                                    'Makanan Tidak Berbakar'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>

                                Makanan Tidak Berbakar

                            </option>


                            <option
                                value="Minuman"
                                <?php
                                echo (
                                    $kategori_jualan
                                    ===
                                    'Minuman'
                                )
                                    ? 'selected'
                                    : '';
                                ?>>

                                Minuman

                            </option>


                        </select>

                    </div>


                    <!-- TYPE -->

                    <div class="form-group">

                        <label>

                            Jenis Kategori Jualan

                            <span class="required">
                                *
                            </span>
                            <?php if ($isLocked('kategori_jualan')): ?>
                                <span class="badge bg-danger text-white ms-2" style="font-size: 11px;"><i class="bi bi-lock-fill"></i> Dikunci oleh Pentadbir</span>
                            <?php endif; ?>

                        </label>


                        <input
                            type="text"
                            name="jenis_kategori_jualan"
                            value="<?php
                                    echo htmlspecialchars(
                                        $jenis_kategori_jualan
                                    );
                                    ?>"
                            placeholder="Contoh: AYAM GUNTING, KEROPOK LEKOR & SOSEJ THAI KUKUS"
                            <?php echo $isLocked('kategori_jualan') ? 'readonly style="background-color: #f1f5f9; cursor: not-allowed;"' : 'required'; ?>>

                    </div>

                    <!-- Pengakuan Pemohon (Dimasukkan kemas di bawah Maklumat Bazar) -->
                    <div class="form-group full" style="margin-top: 15px; padding-top: 15px; border-top: 1px dashed #e2e8f0;">
                        <label class="form-label fw-bold mb-2" style="font-size: 13.5px; color: #1e293b;">
                            Pengakuan Pemohon <span class="required">*</span>
                        </label>
                        <div style="background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 8px; padding: 12px 14px;">
                            <label style="display: flex; align-items: flex-start; gap: 10px; margin: 0; cursor: pointer; font-size: 13px; line-height: 1.55; color: #334155;">
                                <input
                                    type="checkbox"
                                    name="pengakuan"
                                    value="1"
                                    style="width: 17px; height: 17px; margin-top: 2px; accent-color: #00897b; flex-shrink: 0;"
                                    required>
                                <span>
                                    Saya mengaku bahawa semua maklumat yang diberikan adalah benar dan dokumen yang dimuat naik adalah sah. Saya bersetuju dengan syarat-syarat permohonan Bazar Ramadan yang telah ditetapkan oleh Majlis Perbandaran Muar.
                                </span>
                            </label>
                        </div>
                    </div>

                </div>

                <div class="submit-area" style="margin-top: 22px; text-align: center;">
                    <button
                        type="submit"
                        id="btnHantarKemaskini"
                        class="submit-button"
                        style="padding: 11px 28px; font-size: 14px; border-radius: 8px;">
                        <i class="bi bi-pencil-square me-1"></i> Hantar Kemaskini
                    </button>
                    <div class="submit-note" style="margin-top: 8px; font-size: 12px; color: #64748b;">
                        Sila semak semua maklumat sebelum menghantar kemaskini permohonan.
                    </div>
                </div>

            </div>


        </form>


    </div>

</main>


<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    window.__INITIAL_PILIHAN_PETAK__ = '<?php echo htmlspecialchars($pilihan_petak); ?>';

    function updatePilihanPetak() {
        const selLokasi = document.getElementById('lokasi_id');
        const selPetak = document.getElementById('pilihan_petak');
        const badge = document.getElementById('petakBadge');
        if (!selLokasi || !selPetak) return;

        const selectedOption = selLokasi.options[selLokasi.selectedIndex];
        const has2Petak = selectedOption ? (selectedOption.getAttribute('data-has-2petak') === '1') : false;
        const currentPetakVal = selPetak.value;

        selPetak.innerHTML = '';

        if (!selLokasi.value) {
            selPetak.innerHTML = '<option value="">-- Sila Pilih Lokasi Terlebih Dahulu --</option>';
            if (badge) badge.style.display = 'none';
            return;
        }

        // 1 Petak
        const opt1 = document.createElement('option');
        opt1.value = '1 Petak';
        opt1.textContent = '1 Petak';
        selPetak.appendChild(opt1);

        // 2 Petak (untuk Dewan Jubli Intan & Pagoh Jaya sahaja)
        if (has2Petak) {
            const opt2 = document.createElement('option');
            opt2.value = '2 Petak';
            opt2.textContent = '2 Petak';
            selPetak.appendChild(opt2);
        }

        // Berbakar (1 Petak)
        const optBakar = document.createElement('option');
        optBakar.value = 'Berbakar (1 Petak)';
        optBakar.textContent = 'Berbakar (1 Petak)';
        selPetak.appendChild(optBakar);

        // Kekalkan pilihan jika sah, atau semak initial value (tahan huruf besar/kecil & ruang kosong)
        const normPetak = function(v) {
            const s = String(v || '').trim().toLowerCase();
            if (!s) return '';
            if (s.indexOf('berbakar') !== -1) return 'Berbakar (1 Petak)';
            if (s.indexOf('2') !== -1) return '2 Petak';
            if (s.indexOf('1') !== -1) return '1 Petak';
            return String(v || '').trim();
        };
        const curNorm = normPetak(currentPetakVal);
        const initPetak = normPetak(window.__INITIAL_PILIHAN_PETAK__);

        if (curNorm === '2 Petak' && has2Petak) {
            selPetak.value = '2 Petak';
        } else if (curNorm === 'Berbakar (1 Petak)') {
            selPetak.value = 'Berbakar (1 Petak)';
        } else if (curNorm === '1 Petak') {
            selPetak.value = '1 Petak';
        } else if (initPetak) {
            if (initPetak === '2 Petak' && !has2Petak) {
                selPetak.value = '1 Petak';
            } else {
                selPetak.value = initPetak;
            }
        } else {
            selPetak.value = '1 Petak';
        }

        if (!selPetak.value) {
            selPetak.value = '1 Petak';
        }

        handlePetakSelectionChange();
    }

    function handlePetakSelectionChange() {
        const selPetak = document.getElementById('pilihan_petak');
        const badge = document.getElementById('petakBadge');
        const selKategori = document.getElementById('kategori_jualan');

        if (!selPetak) return;
        const val = selPetak.value;

        if (badge) {
            if (val === '2 Petak') {
                badge.textContent = '2 Petak';
                badge.className = 'badge bg-info-subtle text-info border border-info ms-1';
                badge.style.display = 'inline-block';
            } else if (val === 'Berbakar (1 Petak)' || val === 'Berbakar') {
                badge.textContent = 'Berbakar (1 Petak)';
                badge.className = 'badge bg-warning-subtle text-warning border border-warning ms-1';
                badge.style.display = 'inline-block';
            } else if (val === '1 Petak') {
                badge.textContent = '1 Petak';
                badge.className = 'badge bg-success-subtle text-success border border-success ms-1';
                badge.style.display = 'inline-block';
            } else {
                badge.style.display = 'none';
            }
        }

        // Hadkan pilihan Kategori Jualan mengikut Jenis Petak (jangan ubah jika dikunci oleh Pentadbir)
        if (selKategori && !selKategori.disabled) {
            const prevKat = selKategori.value;
            const isBakar = (val.toLowerCase().indexOf('berbakar') !== -1);
            selKategori.innerHTML = '';
            if (isBakar) {
                const opt = document.createElement('option');
                opt.value = 'Makanan Berbakar';
                opt.textContent = 'Makanan Berbakar';
                selKategori.appendChild(opt);
                selKategori.value = 'Makanan Berbakar';
            } else {
                const opt0 = document.createElement('option');
                opt0.value = '';
                opt0.textContent = '-- Pilih Kategori --';
                selKategori.appendChild(opt0);

                ['Makanan Tidak Berbakar', 'Minuman'].forEach(function(k) {
                    const opt = document.createElement('option');
                    opt.value = k;
                    opt.textContent = k;
                    selKategori.appendChild(opt);
                });

                if (prevKat === 'Makanan Tidak Berbakar' || prevKat === 'Minuman') {
                    selKategori.value = prevKat;
                } else {
                    selKategori.value = '';
                }
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        updatePilihanPetak();

        // Papar & skrol ke mesej ralat jika ada (penting untuk telefon supaya pengguna nampak sebab gagal)
        const errAlert = document.querySelector('.form-alert.error');
        if (errAlert) {
            setTimeout(function() {
                errAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 150);
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'error',
                    title: 'Kemaskini Tidak Berjaya',
                    text: errAlert.textContent.trim(),
                    confirmButtonText: 'Faham',
                    confirmButtonColor: '#006666'
                });
            }
        }

        // Semakan saiz & format fail PDF di pihak pengguna (serasi Android/iOS/Google Drive/WhatsApp/CamScanner)
        const allowedPdfMimes = [
            'application/pdf',
            'application/x-pdf',
            'application/acrobat',
            'application/vnd.pdf',
            'text/pdf',
            'text/x-pdf',
            'application/octet-stream',
            'binary/octet-stream'
        ];
        const pdfLimits = {
            'no_kp_pdf': { maxMB: 5, label: 'Salinan MyKad' },
            'ssm_pdf': { maxMB: 10, label: 'Salinan SSM Lengkap' },
            'buku_suntikan_tifoid_pdf': { maxMB: 10, label: 'Buku Suntikan Anti-Tifoid' },
            'sijil_pengendali_makanan_pdf': { maxMB: 10, label: 'Sijil Pengendali Makanan' }
        };
        Object.keys(pdfLimits).forEach(function(fieldName) {
            const inputEl = document.querySelector('input[name="' + fieldName + '"]');
            if (!inputEl) return;
            inputEl.addEventListener('change', function() {
                if (!this.files || !this.files[0]) return;
                const f = this.files[0];
                const cfg = pdfLimits[fieldName];
                const maxBytes = cfg.maxMB * 1024 * 1024;
                const fileName = String(f.name || '');
                const hasDot = fileName.indexOf('.') !== -1;
                const ext = hasDot ? fileName.split('.').pop().toLowerCase() : '';
                const mime = String(f.type || '').toLowerCase();
                if (hasDot && ext !== 'pdf' && (!mime || allowedPdfMimes.indexOf(mime) === -1 || mime === 'application/octet-stream' || mime === 'binary/octet-stream')) {
                    alert(cfg.label + ' mestilah dalam format fail PDF sahaja. Sila tukar gambar kepada PDF terlebih dahulu.');
                    this.value = '';
                    return;
                }
                if (mime && allowedPdfMimes.indexOf(mime) === -1 && ext !== 'pdf') {
                    alert(cfg.label + ' mestilah dalam format fail PDF sahaja. Sila tukar gambar kepada PDF terlebih dahulu.');
                    this.value = '';
                    return;
                }
                if (f.size > maxBytes) {
                    const sizeMB = (f.size / (1024 * 1024)).toFixed(1);
                    alert('Saiz ' + cfg.label + ' (' + sizeMB + 'MB) melebihi had maksimum ' + cfg.maxMB + 'MB. Sila mampatkan fail PDF terlebih dahulu.');
                    this.value = '';
                    return;
                }
            });
        });

        // Pengesahan hantar kemaskini (serasi telefon/tablet/in-app browser & elak klik berganda)
        const kemaskiniForm = document.querySelector('form[enctype="multipart/form-data"]');
        if (kemaskiniForm) {
            let confirmedSubmit = false;
            const btn = document.getElementById('btnHantarKemaskini');
            const defaultBtnHtml = btn ? btn.innerHTML : '<i class="bi bi-pencil-square me-1"></i> Hantar Kemaskini';

            // Pulihkan butang jika pengguna tekan Back di telefon (bfcache Safari/Chrome)
            window.addEventListener('pageshow', function() {
                confirmedSubmit = false;
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = defaultBtnHtml;
                }
            });

            // Skrol ke medan wajib yang belum diisi pada telefon
            kemaskiniForm.addEventListener('invalid', function(ev) {
                if (ev.target && typeof ev.target.scrollIntoView === 'function') {
                    ev.target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }, true);

            kemaskiniForm.addEventListener('submit', function(e) {
                if (confirmedSubmit) {
                    return true;
                }
                let totalBytes = 0;
                kemaskiniForm.querySelectorAll('input[type="file"]').forEach(function(inp) {
                    if (inp.files && inp.files[0]) totalBytes += inp.files[0].size;
                });
                if (totalBytes > 40 * 1024 * 1024) {
                    e.preventDefault();
                    alert('Jumlah saiz semua fail yang dimuat naik (' + (totalBytes / (1024 * 1024)).toFixed(1) + 'MB) melebihi had 40MB. Sila mampatkan fail PDF anda terlebih dahulu.');
                    return false;
                }

                const doSubmit = function() {
                    confirmedSubmit = true;
                    if (btn) {
                        btn.disabled = true;
                        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Menghantar kemaskini... Sila tunggu';
                    }
                    kemaskiniForm.submit();
                };

                if (typeof Swal !== 'undefined') {
                    e.preventDefault();
                    Swal.fire({
                        icon: 'question',
                        title: 'Hantar Kemaskini?',
                        text: 'Adakah anda pasti mahu menghantar kemaskini permohonan ini?',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Hantar',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#006666',
                        cancelButtonColor: '#64748b'
                    }).then(function(res) {
                        if (res.isConfirmed) {
                            doSubmit();
                        }
                    });
                } else {
                    if (!confirm('Adakah anda pasti mahu menghantar kemaskini permohonan ini?')) {
                        e.preventDefault();
                        return false;
                    }
                    confirmedSubmit = true;
                    if (btn) {
                        btn.disabled = true;
                        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Menghantar kemaskini... Sila tunggu';
                    }
                }
            });
        }

        const lockedFields = document.querySelectorAll('.locked-profile-field');
        lockedFields.forEach(function(field) {
            field.addEventListener('click', function(e) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'Maklumat Dikunci',
                        html: 'Maklumat <b>Nama, No. Kad Pengenalan</b> dan <b>No. Telefon</b> diambil secara terus daripada profil akaun anda.<br><br>Sekiranya terdapat sebarang kesilapan atau pindaan, sila kemaskini di bahagian <b>Profil Saya</b>.',
                        showCancelButton: true,
                        confirmButtonText: '<i class="bi bi-person-gear"></i> Kemaskini di Profil Saya',
                        cancelButtonText: 'Tutup',
                        confirmButtonColor: '#006666',
                        cancelButtonColor: '#64748b'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = 'profil.php';
                        }
                    });
                } else {
                    if (confirm('Maklumat ini diambil daripada profil akaun anda dan dikunci. Sekiranya ada kesilapan, adakah anda ingin pergi ke Profil Saya untuk mengemaskininya?')) {
                        window.location.href = 'profil.php';
                    }
                }
            });
        });
    });
</script>
</body>
</html>
<?php
} else {
    // Paparkan senarai status permohonan yang perlu kemaskini
?>
<?php
require_once __DIR__ . '/../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* =========================================================
   CHECK LOGIN
========================================================= */

requirePeniagaAuth('../login_peniaga.php');


/* =========================================================
   ACCOUNT DATA
========================================================= */

$userEmail = $_SESSION['user_emel'] ?? ($_SESSION['peniaga_emel'] ?? '');
$userName  = $_SESSION['user_nama'] ?? ($_SESSION['peniaga_nama'] ?? '');
$peniagaUsername = $_SESSION['peniaga_username'] ?? '';
$userNoKp  = $_SESSION['peniaga_no_kp'] ?? ($_SESSION['user_no_kp'] ?? '');
$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);

$peniagaData = null;
if ($peniagaId > 0 || !empty($userEmail)) {
    $pStmt = $conn->prepare("SELECT * FROM peniaga WHERE id_peniaga = ? OR (email = ? AND email != '') LIMIT 1");
    if ($pStmt) {
        $pStmt->bind_param("is", $peniagaId, $userEmail);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        if ($pRes && $pRes->num_rows > 0) {
            $peniagaData = $pRes->fetch_assoc();
            if (!empty($peniagaData['email'])) $userEmail = $peniagaData['email'];
            if (!empty($peniagaData['nama'])) $userName = $peniagaData['nama'];
            if (!empty($peniagaData['username'])) $peniagaUsername = $peniagaData['username'];
            if (!empty($peniagaData['no_kp'])) $userNoKp = $peniagaData['no_kp'];
        }
        $pStmt->close();
    }
}
$cleanNoKp = preg_replace('/\D/', '', $userNoKp);
$gmail = $userEmail;

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);
/* =========================================================
   GET APPLICATION
   ONLY STATUS != 'Dibatalkan' WILL SHOW
========================================================= */

$applications = [];

$stmt = $conn->prepare("
    SELECT
        id,
        nama_penuh,
        lokasi_bazar,
        kategori_jualan,
        jenis_kategori_jualan,
        catatan_kemaskini,
        status,
        created_at,
        tahun_bazar,
        mohon_buka_kemaskini,
        status_buka_kemaskini,
        sebab_mohon_kemaskini,
        staf_mohon_kemaskini,
        catatan_superadmin
    FROM permohonan_bazar
    WHERE (
        (? != '' AND (gmail = ? OR username = ?))
        OR (? != '' AND username = ?)
        OR (? != '' AND (REPLACE(no_kp, '-', '') = ? OR no_kp = ?))
    )
    ORDER BY id DESC
");

if (!$stmt) {
    die(htmlspecialchars(safeErrorMessage('Ralat pangkalan data. Sila cuba sebentar lagi.', $conn->error), ENT_QUOTES, 'UTF-8'));
}

$stmt->bind_param(
    "ssssssss",
    $userEmail, $userEmail, $userEmail,
    $peniagaUsername, $peniagaUsername,
    $cleanNoKp, $cleanNoKp, $userNoKp
);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $applications[] = $row;
}

$stmt->close();


/* =========================================================
   HTML HEAD & BODY (BORANG KEMASKINI)
========================================================= */

?>
<!DOCTYPE html>
<html lang="ms">
<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <title>
        Kemaskini Permohonan Bazar Ramadan |
        Majlis Perbandaran Muar
    </title>


    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }


        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #263238;
            background: #ffffff;
            line-height: 1.6;
        }


        a {
            text-decoration: none;
            color: inherit;
        }


        /* =====================================================
           PAGE
        ===================================================== */

        .permohonan-page {
            padding: 140px 6% 80px;
            background: #f1f5f4;
            min-height: 100vh;
        }


        .permohonan-container {
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
        }


        /* =====================================================
           BREADCRUMB
        ===================================================== */

        .breadcrumb-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px 20px;
        }


        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 17px;
            flex-wrap: wrap;
        }


        .breadcrumb-title {
            font-size: 18px;
            font-weight: 600;
            color: #263238;
        }


        .breadcrumb a {
            color: #168c7a;
            font-weight: 500;
        }


        .breadcrumb .current {
            color: #555;
            font-weight: 500;
        }


        /* =====================================================
           PAGE HEADER
        ===================================================== */

        .page-header {
            text-align: center;
            margin-bottom: 40px;
        }


        .page-header h1 {
            margin: 0 0 12px;
            color: #263746;
            font-size: 38px;
            line-height: 1.2;
        }


        .page-header p {
            margin: 0;
            color: #687477;
            font-size: 15px;
            line-height: 1.7;
        }


        /* =====================================================
           UPDATE CARD
        ===================================================== */

        .update-card {
            background: #ffffff;
            border: 1px solid #e3ebe9;
            border-radius: 12px;
            padding: 20px;
            min-width: 0;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
            transition: box-shadow 0.2s ease, transform 0.2s ease;
        }

        .update-card:hover {
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.07);
        }

        /* SMALLER ICON */
        .update-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            border-radius: 10px;
            background: #eaf7f2;
            color: #168c83;
            font-size: 20px;
        }

        /* TITLE */
        .update-card h2 {
            margin: 0 0 8px;
            color: #263746;
            font-size: 17px;
            line-height: 1.45;
        }

        /* DESCRIPTION */
        .update-card>p {
            margin: 0 0 15px;
            color: #687477;
            font-size: 12px;
            line-height: 1.6;
        }

        /* APPLICATION INFORMATION */
        .application-info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 14px;
        }

        .info-item {
            min-width: 0;
            padding: 9px 10px;
            background: #f5f8f7;
            border: 1px solid #e3ebe9;
            border-radius: 7px;
        }

        .info-item span {
            display: block;
            margin-bottom: 3px;
            color: #8a9597;
            font-size: 10px;
            line-height: 1.4;
        }

        .info-item strong {
            display: block;
            color: #263746;
            font-size: 12px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        /* UPDATE NOTE */
        .catatan-box {
            padding: 10px 12px;
            margin-bottom: 14px;
            background: #fff8e8;
            border: 1px solid #f0dfad;
            border-radius: 8px;
        }

        .catatan-title {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 5px;
            color: #8a6500;
            font-size: 12px;
            font-weight: 600;
        }

        .catatan-text {
            color: #625b47;
            font-size: 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        /* BUTTON */
        .button-area {
            display: flex;
            justify-content: flex-end;
        }

        .update-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 9px 12px;
            border-radius: 6px;
            background: #168c83;
            color: #ffffff;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            line-height: 1.5;
            transition: 0.2s ease;
        }

        .update-button:hover {
            background: #11756d;
            color: #ffffff;
        }


        /* =====================================================
           EMPTY CARD
        ===================================================== */

        .empty-card {
            background: #ffffff;
            border: 1px solid #e3ebe9;
            border-radius: 18px;

            padding: 55px 30px;

            text-align: center;

            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.03);
        }


        .empty-card i {
            font-size: 45px;
            color: #168c83;
        }


        .empty-card h2 {
            margin: 18px 0 8px;

            color: #263746;
            font-size: 21px;
        }


        .empty-card p {
            margin: 0;

            color: #687477;
            font-size: 14px;
        }


        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;

            margin-top: 22px;
            padding: 11px 20px;

            border: 1px solid #d8e2df;
            border-radius: 8px;

            color: #168c83;
            background: #ffffff;

            font-size: 14px;
            font-weight: 600;
        }


        .back-button:hover {
            background: #f5f8f7;
            color: #11756d;
        }


        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 768px) {

            .permohonan-page {
                padding: 120px 5% 60px;
            }


            .page-header h1 {
                font-size: 30px;
            }


            .update-card {
                padding: 24px;
            }


            .application-info {
                grid-template-columns: 1fr;
            }


            .button-area {
                justify-content: stretch;
            }


            .update-button {
                width: 100%;
            }

        }

        .application-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            align-items: start;
        }

        @media (max-width: 768px) {
            .permohonan-page {
                padding: 115px 5% 45px;
            }

            .page-header {
                margin-bottom: 25px;
            }

            .page-header h1 {
                font-size: 27px;
            }

            .page-header p {
                font-size: 13px;
            }

            .application-grid {
                grid-template-columns: 1fr;
                gap: 14px;
            }

            .update-card {
                padding: 16px;
            }
        }

        @media (min-width: 769px) and (max-width: 1000px) {
            .application-grid {
                gap: 12px;
            }

            .update-card {
                padding: 15px;
            }
        }

        /* =====================================================
   SUCCESS & ERROR MESSAGE
===================================================== */

        .form-alert {
            display: flex;
            align-items: flex-start;
            gap: 12px;

            padding: 16px 20px;
            margin: 0 0 25px;

            border-radius: 10px;

            font-size: 14px;
            line-height: 1.7;

            overflow-wrap: anywhere;
        }

        /* SUCCESS MESSAGE */
        .form-alert.success {
            color: #176b50;
            background: #edf9f2;
            border: 1px solid #bce7cf;
            border-left: 5px solid #239b69;
        }

        .form-alert.success i {
            color: #239b69;
            font-size: 20px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        /* ERROR MESSAGE */
        .form-alert.error {
            color: #a52b35;
            background: #fff1f1;
            border: 1px solid #f2c5c8;
            border-left: 5px solid #dc3545;
        }

        .form-alert.error i {
            color: #dc3545;
            font-size: 20px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        /* MOBILE RESPONSIVE */
        @media (max-width: 576px) {
            .form-alert {
                padding: 13px 15px;
                margin-bottom: 20px;
                font-size: 13px;
                gap: 10px;
            }

            .form-alert i {
                font-size: 18px;
            }
        }
    </style>

</head>
<body>
    <?php include 'header.php'; ?>
    <main class="permohonan-page">


    <div class="permohonan-container">


        <!-- =================================================
             PAGE HEADER
        ================================================== -->

        <div class="page-header">

            <h1>
                Kemaskini Permohonan
            </h1>

            <p>
                Semak maklumat dan catatan yang diberikan
                sebelum membuat kemaskini permohonan anda.
            </p>

        </div>

    </div>

    <!-- =================================================
             SUCCESS MESSAGE
        ================================================== -->

    <?php if (!empty($successMessage)): ?>

        <div class="form-alert success">

            <i class="bi bi-check-circle-fill"></i>

            <?php
            echo htmlspecialchars($successMessage);
            ?>

        </div>

    <?php endif; ?>


    <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

    <?php if (!empty($errorMessage)): ?>

        <div class="form-alert error">

            <i class="bi bi-exclamation-circle-fill"></i>

            <?php
            echo htmlspecialchars($errorMessage);
            ?>

        </div>

    <?php endif; ?>

    <?php if (!empty($applications)): ?>

        <div class="application-grid">

            <?php foreach ($applications as $application): ?>

                <div class="update-card">

                    <div class="update-icon">

                        <i class="bi bi-pencil-square"></i>

                    </div>


                    <h2>
                        <?= ($application['status'] ?? '') === 'Perlu Kemaskini' ? 'Permohonan Memerlukan Kemaskini' : 'Semakan &amp; Kemas Kini Permohonan' ?>
                    </h2>


                    <p>
                        <?= ($application['status'] ?? '') === 'Perlu Kemaskini' 
                            ? 'Permohonan Bazar Ramadan anda memerlukan kemaskini. Sila semak catatan daripada pihak Majlis Perbandaran Muar dan kemas kini maklumat atau dokumen yang diperlukan.' 
                            : 'Peringatan: Sila semak semula butiran permohonan anda. Anda boleh mengemas kini maklumat dan memuat naik dokumen sokongan pembetulan sekiranya terdapat sebarang kesilapan.' ?>
                    </p>


                    <!-- =================================================
                     APPLICATION INFORMATION
                ================================================== -->

                    <div class="application-info">


                        <div class="info-item">

                            <span>
                                Status Permohonan
                            </span>

                            <strong>
                                <?php
                                $curSt = $application['status'] ?? 'Menunggu Semakan';
                                if ($curSt === 'Diluluskan') {
                                    echo '<span style="display:inline-block; background:#10b981; color:#fff; padding:3px 10px; border-radius:12px; font-size:11.5px; font-weight:bold;">Lulus</span>';
                                } elseif ($curSt === 'Ditolak') {
                                    echo '<span style="display:inline-block; background:#ef4444; color:#fff; padding:3px 10px; border-radius:12px; font-size:11.5px; font-weight:bold;">Tolak</span>';
                                } elseif ($curSt === 'Perlu Kemaskini') {
                                    echo '<span style="display:inline-block; background:#f59e0b; color:#fff; padding:3px 10px; border-radius:12px; font-size:11.5px; font-weight:bold;">Perlu Kemaskini</span>';
                                } else {
                                    echo '<span style="display:inline-block; background:#0284c7; color:#fff; padding:3px 10px; border-radius:12px; font-size:11.5px; font-weight:bold;">' . htmlspecialchars($curSt) . '</span>';
                                }
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Nama Pemohon
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['nama_penuh']
                                );
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Lokasi Bazar
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['lokasi_bazar']
                                );
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Kategori Jualan
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['kategori_jualan']
                                );
                                ?>
                            </strong>

                        </div>


                        <div class="info-item">

                            <span>
                                Jenis Kategori Jualan
                            </span>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $application['jenis_kategori_jualan']
                                );
                                ?>
                            </strong>

                        </div>


                    </div>


                    <!-- =================================================
                     CATATAN KEMASKINI
                     ONLY DISPLAY IF THERE IS A NOTE
                ================================================== -->

                    <?php if (!empty($application['catatan_kemaskini'])): ?>

                        <div class="catatan-box">

                            <div class="catatan-title">

                                <i class="bi bi-chat-left-text"></i>

                                Catatan Kemaskini

                            </div>


                            <div class="catatan-text">

                                <?php
                                echo nl2br(
                                    htmlspecialchars(
                                        $application['catatan_kemaskini']
                                    )
                                );
                                ?>

                            </div>

                        </div>

                    <?php endif; ?>


                    <!-- =================================================
                     GO TO DETAIL PAGE / STATUS ACTION
                ================================================== -->

                    <?php
                    $cardIsClosed = isTarikhTutupPermohonan($application['tahun_bazar'] ?? null);
                    $cardBukaStatus = $application['status_buka_kemaskini'] ?? '';
                    $cardMohonBuka = (int)($application['mohon_buka_kemaskini'] ?? 0);
                    $canEditThisCard = (!$cardIsClosed && $application['status'] !== 'Diluluskan') || ($cardBukaStatus === 'Diluluskan');
                    ?>

                    <div class="button-area" style="display: flex; align-items: center; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">

                        <?php if ($canEditThisCard): ?>
                            <?php if ($cardBukaStatus === 'Diluluskan'): ?>
                                <span class="badge" style="background:#fef3c7; color:#92400e; border:1px solid #fde68a; padding:8px 12px; border-radius:8px; font-weight:600; font-size:12px; display:inline-flex; align-items:center; gap:5px;">
                                    <i class="bi bi-shield-check text-warning"></i> Kelulusan Khas Super Admin
                                </span>
                            <?php elseif (!$cardIsClosed): ?>
                                <span class="badge" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; padding:8px 12px; border-radius:8px; font-weight:600; font-size:12px; display:inline-flex; align-items:center; gap:5px;">
                                    <i class="bi bi-clock-history text-success"></i> Dibuka Sebelum Tarikh Tutup
                                </span>
                            <?php endif; ?>

                            <a
                                href="kemaskini.php?id=<?php echo (int)$application['id']; ?>"
                                class="update-button"
                                style="<?= ($cardBukaStatus === 'Diluluskan') ? 'background: #f59e0b; border-color: #d97706;' : '' ?>">
                                <i class="bi bi-pencil-square"></i>
                                Kemaskini Permohonan
                            </a>

                        <?php elseif ($cardMohonBuka === 1 && $cardBukaStatus === 'Menunggu Kelulusan'): ?>
                            <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 10px 14px; font-size: 13px; color: #92400e; display: inline-flex; align-items: center; gap: 8px;">
                                <i class="bi bi-hourglass-split" style="font-size: 16px; color: #d97706;"></i>
                                <span>Permohonan buka kemaskini telah dihantar oleh Staf dan <b>sedang menunggu kelulusan Super Admin</b>.</span>
                            </div>

                        <?php elseif ($application['status'] === 'Diluluskan'): ?>
                            <span style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 8px 14px; border-radius: 8px; font-weight: 600; font-size: 13px; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="bi bi-check-circle-fill text-success"></i> Permohonan Telah Diluluskan
                            </span>

                        <?php else: ?>
                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 14px; font-size: 12.5px; color: #64748b; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="bi bi-lock-fill" style="color: #94a3b8;"></i>
                                <span>Tarikh tutup telah berakhir. Sila hubungi urus setia MPM jika perlu kemas kini.</span>
                            </div>
                        <?php endif; ?>

                    </div>


                </div>

            <?php endforeach; ?>
        </div>
    <?php else: ?>


        <!-- =================================================
                 NO APPLICATION
            ================================================== -->

        <div class="empty-card">

            <i class="bi bi-check-circle"></i>

            <h2>
                Tiada Permohonan Untuk Dikemaskini
            </h2>

            <p>
                Pada masa ini, tiada permohonan Bazar Ramadan
                yang memerlukan kemaskini.
            </p>

        </div>


    <?php endif; ?>


    </div>



</main>


<?php 
include 'footer.php'; 
?>
</body>
</html>
<?php
}
?>
