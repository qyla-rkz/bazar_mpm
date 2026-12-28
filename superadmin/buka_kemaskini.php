<?php
/**
 * MODUL KELULUSAN BUKA KEMASKINI PERMOHONAN - SUPER ADMIN
 * SMART BAZAR@MUAR
 * 
 * Membolehkan Super Admin menyemak dan meluluskan/menolak permohonan staf
 * untuk membuka semula permohonan peniaga bagi kemas kini selepas tarikh tutup.
 * Super Admin mempunyai kuasa penuh untuk memilih dan menetapkan maklumat/dokumen
 * mana yang DIKUNCI (tidak boleh diubah oleh peniaga).
 */

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/email_function.php';

// Semak peranan pengguna (Hanya Super Admin)
requireStaffRole(['Super Admin']);

$successMsg = '';
$errorMsg = '';
$namaSuperAdmin = trim($_SESSION['user_staf'] ?? ($_SESSION['user_nama'] ?? 'Super Admin MPM'));

// =========================================================
// TINDAKAN POST
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
    $action = $_POST['action'] ?? '';

    // 1. LULUSKAN PERMOHONAN BUKA KEMASKINI BESERTA PILIHAN SEKATAN MEDAN
    if ($action === 'lulus_buka_kemaskini') {
        $appId = (int)($_POST['id'] ?? 0);
        $catatanSuperadmin = trim($_POST['catatan_superadmin'] ?? '');
        $lockedFields = isset($_POST['locked_fields']) && is_array($_POST['locked_fields']) ? $_POST['locked_fields'] : [];
        
        $tarikhTamatInput = trim($_POST['tarikh_tamat_kemaskini'] ?? '');
        $masaTamatInput = trim($_POST['masa_tamat_kemaskini'] ?? '');
        $tarikhTamatDb = null;
        if (!empty($tarikhTamatInput)) {
            $masaVal = !empty($masaTamatInput) ? $masaTamatInput : '23:59:59';
            $tarikhTamatDb = date('Y-m-d H:i:s', strtotime($tarikhTamatInput . ' ' . $masaVal));
        }

        // Simpan senarai kunci dalam bentuk JSON
        $lockedJson = !empty($lockedFields) ? json_encode(array_values($lockedFields)) : NULL;

        if ($appId <= 0) {
            $errorMsg = "ID permohonan tidak sah.";
        } else {
            $stmtC = $conn->prepare("SELECT * FROM permohonan_bazar WHERE id = ? LIMIT 1");
            $stmtC->bind_param("i", $appId);
            $stmtC->execute();
            $resC = $stmtC->get_result();
            $appData = ($resC && $resC->num_rows > 0) ? $resC->fetch_assoc() : null;
            $stmtC->close();

            if (!$appData) {
                $errorMsg = "Rekod permohonan tidak dijumpai.";
            } else {
                // Tentukan catatan rasmi yang akan dilihat oleh peniaga
                $catatanMuktamad = !empty($catatanSuperadmin) ? $catatanSuperadmin : (!empty($appData['sebab_mohon_kemaskini']) ? $appData['sebab_mohon_kemaskini'] : 'Pihak pengurusan Majlis telah meluluskan permohonan pembukaan kemas kini maklumat/dokumen anda.');

                // Kemaskini permohonan
                $upSql = "UPDATE permohonan_bazar SET 
                            status = 'Perlu Kemaskini',
                            status_buka_kemaskini = 'Diluluskan',
                            catatan_kemaskini = ?,
                            catatan_superadmin = ?,
                            diluluskan_oleh_superadmin = ?,
                            tarikh_lulus_kemaskini = NOW(),
                            tarikh_tamat_kemaskini = ?,
                            maklumat_dikunci = ?
                          WHERE id = ?";
                $upStmt = $conn->prepare($upSql);
                if ($upStmt) {
                    $upStmt->bind_param("sssssi", $catatanMuktamad, $catatanSuperadmin, $namaSuperAdmin, $tarikhTamatDb, $lockedJson, $appId);
                    if ($upStmt->execute()) {
                        // Ambil e-mel peniaga untuk notifikasi
                        $targetEmail = trim($appData['gmail'] ?? '');
                        if (!empty($appData['username'])) {
                            $uStmt = $conn->prepare("SELECT email FROM peniaga WHERE username = ? LIMIT 1");
                            if ($uStmt) {
                                $uStmt->bind_param("s", $appData['username']);
                                $uStmt->execute();
                                $uRes = $uStmt->get_result();
                                if ($uRow = $uRes->fetch_assoc()) {
                                    if (!empty($uRow['email'])) $targetEmail = trim($uRow['email']);
                                }
                                $uStmt->close();
                            }
                        }

                        // Hantar e-mel rasmi
                        if (!empty($targetEmail)) {
                            $catatanEmail = $catatanMuktamad;
                            if ($tarikhTamatDb) {
                                $catatanEmail .= " (Sila lengkapkan kemas kini sebelum: " . date('d/m/Y h:i A', strtotime($tarikhTamatDb)) . ")";
                            }
                            @sendPermohonanEmail($targetEmail, $appData['nama_penuh'], 'Perlu Kemaskini', $catatanEmail, '', $appData);
                        }

                        logAuditActivity($conn, 'LULUS_BUKA_KEMASKINI', 'Super Admin meluluskan buka kemaskini bagi ' . ($appData['nama_penuh'] ?? '') . ($tarikhTamatDb ? ' | Tamat: ' . $tarikhTamatDb : ''), $appId);

                        $successMsg = "Permohonan pembukaan kemas kini bagi <strong>" . htmlspecialchars($appData['nama_penuh']) . "</strong> telah berjaya diluluskan" . ($tarikhTamatDb ? " dengan tempoh tutup pada <strong>" . date('d/m/Y h:i A', strtotime($tarikhTamatDb)) . "</strong>" : "") . ". Peniaga kini boleh mengemas kini maklumat mengikut sekatan dan tempoh yang ditetapkan.";
                    } else {
                        $errorMsg = safeErrorMessage('Gagal mengemas kini pangkalan data.', $conn->error);
                    }
                    $upStmt->close();
                } else {
                    $errorMsg = safeErrorMessage('Ralat penyediaan pangkalan data.', $conn->error);
                }
            }
        }
    }

    // 2. TOLAK PERMOHONAN BUKA KEMASKINI
    elseif ($action === 'tolak_buka_kemaskini') {
        $appId = (int)($_POST['id'] ?? 0);
        $sebabTolak = trim($_POST['sebab_tolak'] ?? '');

        if ($appId <= 0) {
            $errorMsg = "ID permohonan tidak sah.";
        } else {
            $stmtT = $conn->prepare("SELECT nama_penuh FROM permohonan_bazar WHERE id = ? LIMIT 1");
            $stmtT->bind_param("i", $appId);
            $stmtT->execute();
            $resT = $stmtT->get_result();
            $tData = ($resT && $resT->num_rows > 0) ? $resT->fetch_assoc() : null;
            $stmtT->close();

            if (!$tData) {
                $errorMsg = "Rekod permohonan tidak dijumpai.";
            } else {
                $upSql = "UPDATE permohonan_bazar SET 
                            status_buka_kemaskini = 'Ditolak',
                            catatan_superadmin = ?,
                            diluluskan_oleh_superadmin = ?,
                            tarikh_lulus_kemaskini = NOW()
                          WHERE id = ?";
                $upStmt = $conn->prepare($upSql);
                if ($upStmt) {
                    $upStmt->bind_param("ssi", $sebabTolak, $namaSuperAdmin, $appId);
                    if ($upStmt->execute()) {
                        logAuditActivity($conn, 'TOLAK_BUKA_KEMASKINI', 'Super Admin menolak buka kemaskini bagi ' . ($tData['nama_penuh'] ?? '') . ' | Sebab: ' . $sebabTolak, $appId);
                        $successMsg = "Permohonan buka kemas kini bagi <strong>" . htmlspecialchars($tData['nama_penuh']) . "</strong> telah ditolak.";
                    } else {
                        $errorMsg = safeErrorMessage('Gagal mengemas kini status penolakan.', $conn->error);
                    }
                    $upStmt->close();
                }
            }
        }
    } elseif ($action === 'hantar_peringatan_semua') {
        $tahunPeringatan = trim($_POST['tahun'] ?? date('Y'));
        $lokasiPeringatan = trim($_POST['lokasi_bazar'] ?? 'Semua Lokasi');
        $catatanPeringatan = trim($_POST['catatan'] ?? '');

        $pSql = "SELECT id, username, gmail, nama_penuh, no_kp, no_telefon, lokasi_bazar, kategori_jualan, jenis_kategori_jualan, pilihan_petak, status, tahun_bazar FROM permohonan_bazar WHERE (tahun_bazar = ? OR (tahun_bazar IS NULL AND ? = ''))";
        $pParams = [$tahunPeringatan, $tahunPeringatan];
        $pTypes = "ss";

        if ($lokasiPeringatan !== 'Semua Lokasi' && !empty($lokasiPeringatan)) {
            $pSql .= " AND lokasi_bazar = ?";
            $pParams[] = $lokasiPeringatan;
            $pTypes .= "s";
        }

        $pStmt = $conn->prepare($pSql);
        $pStmt->bind_param($pTypes, ...$pParams);
        $pStmt->execute();
        $pRes = $pStmt->get_result();

        $bilPeringatanHantar = 0;
        @set_time_limit(300);

        while ($pRow = $pRes->fetch_assoc()) {
            $targetEmail = '';
            if (!empty($pRow['username'])) {
                $uStmt = $conn->prepare("SELECT email FROM peniaga WHERE username = ? LIMIT 1");
                if ($uStmt) {
                    $uStmt->bind_param("s", $pRow['username']);
                    $uStmt->execute();
                    $uRes = $uStmt->get_result();
                    if ($uRow = $uRes->fetch_assoc()) {
                        $targetEmail = trim($uRow['email'] ?? '');
                    }
                    $uStmt->close();
                }
            }
            if (empty($targetEmail) && !empty($pRow['gmail'])) {
                $targetEmail = trim($pRow['gmail']);
            }

            if (!empty($targetEmail)) {
                $sent = sendPeringatanSemakanEmail($targetEmail, $pRow['nama_penuh'], array_merge($pRow, ['catatan_tambahan' => $catatanPeringatan]));
                if ($sent) {
                    $bilPeringatanHantar++;
                }
            }
        }
        $pStmt->close();

        logAuditActivity($conn, 'HANTAR_PERINGATAN_SEMUA', "Hantar e-mel peringatan semakan tahun {$tahunPeringatan} ({$lokasiPeringatan}) kepada {$bilPeringatanHantar} pemohon");
        $successMsg = "E-mel peringatan semakan permohonan (makluman boleh dikemas kini) telah berjaya dihantar kepada {$bilPeringatanHantar} orang pemohon petak.";
    }
    }
}

// =========================================================
// DATA & STATISTIK
// =========================================================
$statMenunggu = (int)($conn->query("SELECT COUNT(*) AS c FROM permohonan_bazar WHERE mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Menunggu Kelulusan'")->fetch_assoc()['c'] ?? 0);
$statLulus = (int)($conn->query("SELECT COUNT(*) AS c FROM permohonan_bazar WHERE mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Diluluskan'")->fetch_assoc()['c'] ?? 0);
$statSelesai = (int)($conn->query("SELECT COUNT(*) AS c FROM permohonan_bazar WHERE mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Telah Dikemaskini'")->fetch_assoc()['c'] ?? 0);
$statTolak = (int)($conn->query("SELECT COUNT(*) AS c FROM permohonan_bazar WHERE mohon_buka_kemaskini = 1 AND status_buka_kemaskini = 'Ditolak'")->fetch_assoc()['c'] ?? 0);
$statJumlah = $statMenunggu + $statLulus + $statSelesai + $statTolak;

// Tapisan / Filter & Tab
$activeTab = trim($_GET['tab'] ?? 'senarai');
$filterStatus = trim($_GET['status'] ?? 'Semua');
if ($filterStatus === 'Telah Dikemaskini') {
    $activeTab = 'sejarah';
} elseif ($filterStatus === 'Diluluskan' && !isset($_GET['tab'])) {
    $activeTab = 'diluluskan';
} elseif ($filterStatus === 'Diluluskan' && $activeTab === 'senarai') {
    $activeTab = 'diluluskan';
}
if (!in_array($activeTab, ['senarai', 'diluluskan', 'sejarah'], true)) {
    $activeTab = 'senarai';
}

$carian = trim($_GET['carian'] ?? '');
$tahunFilter = trim($_GET['tahun'] ?? 'Semua');

$whereClauses = ["mohon_buka_kemaskini = 1"];
$params = [];
$types = "";

if ($activeTab === 'sejarah') {
    $whereClauses[] = "status_buka_kemaskini = 'Telah Dikemaskini'";
} elseif ($activeTab === 'diluluskan') {
    $whereClauses[] = "status_buka_kemaskini = 'Diluluskan'";
} else {
    $whereClauses[] = "status_buka_kemaskini NOT IN ('Diluluskan', 'Telah Dikemaskini')";
    if ($filterStatus !== '' && $filterStatus !== 'Semua' && in_array($filterStatus, ['Menunggu Kelulusan', 'Ditolak'], true)) {
        $whereClauses[] = "status_buka_kemaskini = ?";
        $params[] = $filterStatus;
        $types .= "s";
    }
}

if ($carian !== '') {
    $whereClauses[] = "(nama_penuh LIKE ? OR no_kp LIKE ? OR no_telefon LIKE ? OR lokasi_bazar LIKE ?)";
    $like = "%" . $carian . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "ssss";
}

if ($tahunFilter !== '' && $tahunFilter !== 'Semua') {
    $whereClauses[] = "tahun_bazar = ?";
    $params[] = $tahunFilter;
    $types .= "s";
}

$whereSql = implode(" AND ", $whereClauses);
if ($activeTab === 'sejarah') {
    $orderBySql = "tarikh_kemaskini DESC, tarikh_lulus_kemaskini DESC, id DESC";
} elseif ($activeTab === 'diluluskan') {
    $orderBySql = "tarikh_lulus_kemaskini DESC, id DESC";
} else {
    $orderBySql = "CASE WHEN status_buka_kemaskini = 'Menunggu Kelulusan' THEN 1 ELSE 2 END ASC, tarikh_mohon_kemaskini DESC, id DESC";
}

// Pagination (10 rekod per halaman untuk semua jadual)
$perPage = 10;
$currentPage = max(1, (int)($_GET['p'] ?? 1));
$totalRecords = 0;

$sqlCount = "SELECT COUNT(*) AS total FROM permohonan_bazar WHERE {$whereSql}";
$stmtCnt = $conn->prepare($sqlCount);
if ($stmtCnt) {
    if (!empty($params)) {
        $stmtCnt->bind_param($types, ...$params);
    }
    $stmtCnt->execute();
    $totalRecords = (int)($stmtCnt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmtCnt->close();
}

$totalPages = max(1, (int)ceil($totalRecords / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;

$sqlList = "SELECT id, nama_penuh, no_kp, no_telefon, gmail, username, lokasi_bazar, pilihan_petak, kategori_jualan, jenis_kategori_jualan, status, mohon_buka_kemaskini, status_buka_kemaskini, sebab_mohon_kemaskini, staf_mohon_kemaskini, tarikh_mohon_kemaskini, diluluskan_oleh_superadmin, tarikh_lulus_kemaskini, tarikh_tamat_kemaskini, tarikh_kemaskini, catatan_superadmin, maklumat_dikunci, tahun_bazar
            FROM permohonan_bazar
            WHERE {$whereSql}
            ORDER BY {$orderBySql}
            LIMIT ? OFFSET ?";

$senaraiPermohonan = [];
$stmtL = $conn->prepare($sqlList);
if ($stmtL) {
    $listParams = array_merge($params, [$perPage, $offset]);
    $listTypes = $types . "ii";
    $stmtL->bind_param($listTypes, ...$listParams);
    $stmtL->execute();
    $senaraiPermohonan = $stmtL->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtL->close();
}

// Helper bina URL pagination sambil kekalkan tab & tapisan
$buildPageUrl = function(int $targetPage) use ($activeTab, $filterStatus, $carian, $tahunFilter): string {
    $q = [
        'page' => 'buka_kemaskini',
        'tab'  => $activeTab,
        'p'    => $targetPage,
    ];
    if ($activeTab === 'senarai' && $filterStatus !== '' && $filterStatus !== 'Semua') {
        $q['status'] = $filterStatus;
    }
    if ($carian !== '') {
        $q['carian'] = $carian;
    }
    if ($tahunFilter !== '' && $tahunFilter !== 'Semua') {
        $q['tahun'] = $tahunFilter;
    }
    return 'dashboard.php?' . http_build_query($q);
};

// Dapatkan senarai tahun untuk dropdown (gabungkan rekod permohonan dan tetapan sesi)
$tahunList = [];
$tRes = $conn->query("
    SELECT tahun_bazar AS tahun FROM permohonan_bazar WHERE tahun_bazar IS NOT NULL AND tahun_bazar > 0
    UNION
    SELECT tahun FROM tetapan_permohonan WHERE tahun IS NOT NULL AND tahun != ''
    ORDER BY tahun DESC
");
if ($tRes) {
    while ($tRow = $tRes->fetch_assoc()) {
        $tahunList[] = (string)$tRow['tahun'];
    }
}
if (empty($tahunList) || !in_array(date('Y'), $tahunList)) {
    $tahunList[] = (string)date('Y');
}
$tahunList = array_values(array_unique($tahunList));
rsort($tahunList);

// Dapatkan senarai lokasi bazar untuk borang peringatan
$lokasiList = [];
$locRes = $conn->query("SELECT nama_lokasi FROM lokasi_bazar ORDER BY nama_lokasi ASC");
if ($locRes) {
    while ($lRow = $locRes->fetch_assoc()) {
        $lokasiList[] = $lRow['nama_lokasi'];
    }
}

// Tentukan tahun semasa / aktif
$tahunSemasa = (string)date('Y');
$chkAktif = $conn->query("SELECT tahun FROM tetapan_permohonan WHERE status = 'Aktif' ORDER BY (NOW() BETWEEN CONCAT(tarikh_mula, ' ', masa_mula) AND CONCAT(tarikh_tutup, ' ', masa_tutup)) DESC, tahun DESC LIMIT 1");
if ($chkAktif && $rowAktif = $chkAktif->fetch_assoc()) {
    $tahunSemasa = (string)$rowAktif['tahun'];
} elseif (!empty($tahunList)) {
    $tahunSemasa = $tahunList[0];
}

// Kamus label medan dikunci
$kunciLabelMap = [
    'lokasi_petak'     => 'Lokasi & Petak',
    'kategori_jualan'  => 'Kategori Jualan',
    'dokumen_ic'       => 'Kad Pengenalan',
    'dokumen_suntikan' => 'Suntikan Tifoid',
    'dokumen_sijil'    => 'Sijil Pengendali Makanan',
    'dokumen_ssm'      => 'SSM / Lesen',
    'gambar_pemohon'   => 'Gambar Pemohon'
];
?>

<style>
    .buka-kemaskini-wrap {
        padding: 5px 0 35px;
    }

    .page-header-box {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    .page-header-box h2 {
        font-size: 24px;
        font-weight: 800;
        color: #164e47;
        margin: 0;
    }

    .page-header-box p {
        margin: 5px 0 0;
        color: #6b7d79;
        font-size: 14px;
    }

    .stat-badge-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
        gap: 15px;
        margin-bottom: 25px;
    }

    .stat-card-custom {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 14px;
        padding: 16px 20px;
        display: flex;
        align-items: center;
        gap: 15px;
        box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
        text-decoration: none;
        color: inherit;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    .stat-card-custom:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(38, 59, 58, 0.08);
    }

    .stat-card-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        flex-shrink: 0;
    }

    .stat-card-info h4 {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
        color: #164e47;
    }

    .stat-card-info span {
        font-size: 13px;
        color: #6b7d79;
        font-weight: 600;
    }

    .card-panel {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 14px;
        padding: 22px;
        margin-bottom: 25px;
        box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
    }

    .card-panel-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 18px;
        padding-bottom: 14px;
        border-bottom: 1px solid #edf2f1;
    }

    .card-panel-title {
        font-size: 17px;
        font-weight: 800;
        color: #164e47;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .lock-option-card {
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        padding: 12px 14px;
        margin-bottom: 10px;
        background: #f8fafc;
        transition: border-color 0.15s ease, background-color 0.15s ease;
        cursor: pointer;
    }

    .lock-option-card:hover {
        border-color: #cbd5e1;
        background: #f1f5f9;
    }

    .lock-option-card.active-lock {
        border-color: #ef4444;
        background: #fef2f2;
    }

    .badge-lock-tag {
        font-size: 11px;
        background: #fee2e2;
        color: #dc2626;
        border: 1px solid #fca5a5;
        border-radius: 6px;
        padding: 2px 7px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin: 2px 2px 0 0;
    }

    .card-box {
        background: #ffffff;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        margin-bottom: 24px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.02);
        overflow: hidden;
    }

    .card-box-header {
        padding: 18px 24px;
        border-bottom: 1px solid #e2e8f0;
        background: #fafbfc;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }

    .card-box-header h3 {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .card-box-body {
        padding: 24px;
    }

    .form-label {
        font-weight: 600;
        font-size: 13px;
        color: #334155;
        margin-bottom: 6px;
    }

    .bk-tab-nav {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 18px;
        padding-bottom: 14px;
        border-bottom: 1px solid #edf2f1;
    }

    .bk-tab-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 9px 16px;
        border-radius: 10px;
        font-size: 13.5px;
        font-weight: 700;
        text-decoration: none;
        color: #475569;
        background: #f8fafc;
        border: 1.5px solid #e2e8f0;
        transition: all 0.15s ease;
    }

    .bk-tab-link:hover {
        background: #f1f5f9;
        color: #0f172a;
        border-color: #cbd5e1;
    }

    .bk-tab-link.active {
        background: #164e47;
        color: #ffffff;
        border-color: #164e47;
        box-shadow: 0 3px 10px rgba(22, 78, 71, 0.18);
    }

    .bk-tab-link.active-diluluskan {
        background: #15803d;
        color: #ffffff;
        border-color: #15803d;
        box-shadow: 0 3px 10px rgba(21, 128, 61, 0.2);
    }

    .bk-tab-link.active-sejarah {
        background: #5b21b6;
        color: #ffffff;
        border-color: #5b21b6;
        box-shadow: 0 3px 10px rgba(91, 33, 182, 0.18);
    }

    .bk-pagination-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid #edf2f1;
    }

    .bk-pagination-info {
        font-size: 13px;
        color: #64748b;
        font-weight: 500;
    }

    .bk-pagination .page-link {
        color: #164e47;
        border-color: #dce6e4;
        font-size: 13px;
        font-weight: 600;
        padding: 6px 12px;
    }

    .bk-pagination .page-item.active .page-link {
        background-color: #164e47;
        border-color: #164e47;
        color: #ffffff;
    }

    .bk-pagination .page-item.disabled .page-link {
        color: #94a3b8;
        background-color: #f8fafc;
    }
</style>

<div class="buka-kemaskini-wrap">

    <!-- Header Box -->
    <div class="page-header-box">
        <div>
            <h2><i class="bi bi-unlock-fill me-2 text-warning"></i> Kelulusan Buka Kemas Kini Permohonan</h2>
            <p>Semak dan luluskan permohonan staf untuk membuka semula sesi kemas kini permohonan peniaga selepas tarikh tutup berserta kawalan sekatan maklumat.</p>
        </div>
    </div>

    <!-- Alert Mesej -->
    <?php if (!empty($successMsg)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-4" role="alert" style="border-radius: 10px;">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div><?= $successMsg ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMsg)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-4" role="alert" style="border-radius: 10px;">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <div><?= htmlspecialchars($errorMsg) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Statistik Ringkas -->
    <div class="stat-badge-grid">
        <a href="dashboard.php?page=buka_kemaskini&tab=senarai&status=Menunggu+Kelulusan" class="stat-card-custom" style="<?= $statMenunggu > 0 ? 'border: 2px solid #f59e0b; background: #fffdf5;' : '' ?>">
            <div class="stat-card-icon" style="background: #fef3c7; color: #d97706;">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="<?= $statMenunggu > 0 ? 'color: #d97706;' : '' ?>"><?= number_format($statMenunggu) ?></h4>
                <span>Menunggu Tindakan</span>
            </div>
        </a>

        <a href="dashboard.php?page=buka_kemaskini&tab=diluluskan" class="stat-card-custom" style="<?= $activeTab === 'diluluskan' ? 'border: 2px solid #15803d; background: #f0fdf4;' : '' ?>">
            <div class="stat-card-icon" style="background: #e6f4f2; color: #16866a;">
                <i class="bi bi-check2-circle"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="<?= $activeTab === 'diluluskan' ? 'color: #15803d;' : '' ?>"><?= number_format($statLulus) ?></h4>
                <span>Telah Diluluskan</span>
            </div>
        </a>

        <a href="dashboard.php?page=buka_kemaskini&tab=sejarah" class="stat-card-custom" style="<?= $activeTab === 'sejarah' ? 'border: 2px solid #7c3aed; background: #faf5ff;' : '' ?>">
            <div class="stat-card-icon" style="background: #ede9fe; color: #6d28d9;">
                <i class="bi bi-clock-history"></i>
            </div>
            <div class="stat-card-info">
                <h4 style="<?= $activeTab === 'sejarah' ? 'color: #6d28d9;' : '' ?>"><?= number_format($statSelesai) ?></h4>
                <span>Sejarah Kemas Kini</span>
            </div>
        </a>

        <a href="dashboard.php?page=buka_kemaskini&tab=senarai&status=Ditolak" class="stat-card-custom">
            <div class="stat-card-icon" style="background: #fee2e2; color: #dc2626;">
                <i class="bi bi-x-circle"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= number_format($statTolak) ?></h4>
                <span>Permohonan Ditolak</span>
            </div>
        </a>

        <a href="dashboard.php?page=buka_kemaskini&tab=senarai&status=Semua" class="stat-card-custom">
            <div class="stat-card-icon" style="background: #e0f2fe; color: #0284c7;">
                <i class="bi bi-folder2-open"></i>
            </div>
            <div class="stat-card-info">
                <h4><?= number_format($statJumlah) ?></h4>
                <span>Jumlah Keseluruhan</span>
            </div>
        </a>
    </div>

    <!-- KOTAK HANTAR E-MEL PERINGATAN KEPADA SEMUA PEMOHON PETAK -->
    <div class="card-box" style="border: 1.5px solid #fde047;">
        <div class="card-box-header" style="background: #fefce8; border-bottom: 1px solid #fef08a;">
            <h3 style="color: #854d0e;">
                <i class="bi bi-bell-fill text-warning"></i> Hantar E-mel Peringatan Semakan Permohonan (Kepada Semua Pemohon Petak)
            </h3>
            <span class="badge bg-warning text-dark fw-bold">Peringatan Boleh Dikemas Kini</span>
        </div>
        <div class="card-box-body">
            <p class="text-muted small mb-3">
                Sistem akan menghantar satu e-mel peringatan rasmi daripada MPM kepada <strong>semua pemohon petak</strong> untuk sesi tahun yang dipilih. E-mel ini memberi peringatan kepada peniaga supaya membuat semakan semula ke atas butiran permohonan dan dokumen mereka, serta memaklumkan bahawa <strong>permohonan tersebut boleh dikemas kini</strong> sekiranya terdapat pembetulan.
            </p>
            <form method="POST" action="dashboard.php?page=buka_kemaskini" onsubmit="return confirm('PENTING: Adakah anda pasti mahu menghantar e-mel peringatan semakan permohonan kepada SEMUA pemohon petak bagi tapisan ini?\n\nSemua pemohon akan menerima e-mel peringatan memaklumkan bahawa permohonan mereka boleh dikemas kini.');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="hantar_peringatan_semua">
                
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Tahun Bazar <span class="text-danger">*</span></label>
                        <select name="tahun" class="form-select" required>
                            <?php foreach ($tahunList as $thn): ?>
                                <option value="<?= htmlspecialchars($thn) ?>" <?= $thn === $tahunSemasa ? 'selected' : '' ?>>
                                    Bazar Ramadan <?= htmlspecialchars($thn) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Lokasi Tapak Bazar</label>
                        <select name="lokasi_bazar" class="form-select">
                            <option value="Semua Lokasi">-- Semua Lokasi Bazar (Semua Pemohon) --</option>
                            <?php foreach ($lokasiList as $locName): ?>
                                <option value="<?= htmlspecialchars($locName) ?>">
                                    <?= htmlspecialchars($locName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <label class="form-label">Nota / Pesanan Tambahan MPM (Pilihan)</label>
                        <input type="text" name="catatan" class="form-control" placeholder="Cth: Sila pastikan suntikan tifoid dan SSM masih dalam tempoh sah.">
                    </div>

                    <div class="col-12 d-flex justify-content-end pt-2">
                        <button type="submit" class="btn btn-warning fw-bold text-dark d-inline-flex align-items-center gap-2 shadow-sm px-4 py-2" style="border-radius: 8px;">
                            <i class="bi bi-send-fill"></i> Hantar E-mel Peringatan Kepada Semua Pemohon
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Panel Utama -->
    <div class="card-panel">
        <!-- Tab Navigasi: Senarai Permintaan vs Buka Kemas Kini Diluluskan vs Sejarah -->
        <div class="bk-tab-nav">
            <a href="dashboard.php?page=buka_kemaskini&tab=senarai&tahun=<?= urlencode($tahunFilter) ?>"
               class="bk-tab-link <?= $activeTab === 'senarai' ? 'active' : '' ?>">
                <i class="bi bi-card-checklist"></i>
                <span>Senarai Permintaan</span>
                <?php if ($statMenunggu > 0): ?>
                    <span class="badge bg-warning text-dark rounded-pill"><?= number_format($statMenunggu) ?></span>
                <?php endif; ?>
            </a>
            <a href="dashboard.php?page=buka_kemaskini&tab=diluluskan&tahun=<?= urlencode($tahunFilter) ?>"
               class="bk-tab-link <?= $activeTab === 'diluluskan' ? 'active-diluluskan' : '' ?>">
                <i class="bi bi-check2-circle"></i>
                <span>Buka Kemas Kini Diluluskan</span>
                <span class="badge <?= $activeTab === 'diluluskan' ? 'bg-light text-success' : 'bg-success-subtle text-success' ?> rounded-pill"><?= number_format($statLulus) ?></span>
            </a>
            <a href="dashboard.php?page=buka_kemaskini&tab=sejarah&tahun=<?= urlencode($tahunFilter) ?>"
               class="bk-tab-link <?= $activeTab === 'sejarah' ? 'active-sejarah' : '' ?>">
                <i class="bi bi-clock-history"></i>
                <span>Sejarah Buka Kemas Kini</span>
                <span class="badge <?= $activeTab === 'sejarah' ? 'bg-light text-dark' : 'bg-secondary-subtle text-secondary' ?> rounded-pill"><?= number_format($statSelesai) ?></span>
            </a>
        </div>

        <div class="card-panel-header">
            <div>
                <?php if ($activeTab === 'sejarah'): ?>
                    <h3 class="card-panel-title" style="color: #5b21b6;">
                        <i class="bi bi-clock-history" style="color: #7c3aed;"></i>
                        Sejarah Buka Kemas Kini (Telah Dikemaskini Peniaga)
                    </h3>
                    <span class="text-muted small">Rekod permohonan yang telah diluluskan buka kemas kini oleh Super Admin dan telah selesai dikemas kini oleh peniaga.</span>
                <?php elseif ($activeTab === 'diluluskan'): ?>
                    <h3 class="card-panel-title" style="color: #15803d;">
                        <i class="bi bi-check2-circle text-success"></i>
                        Senarai Buka Kemas Kini Diluluskan
                    </h3>
                    <span class="text-muted small">Rekod permohonan yang telah diluluskan buka kemas kini oleh Super Admin dan sedang dibuka untuk peniaga mengemas kini maklumat.</span>
                <?php else: ?>
                    <h3 class="card-panel-title">
                        <i class="bi bi-card-checklist text-success"></i>
                        Senarai Permintaan Buka Kemas Kini
                    </h3>
                    <span class="text-muted small">Peniaga hanya boleh mengemas kini maklumat sekiranya permohonan staf diluluskan oleh Super Admin.</span>
                <?php endif; ?>
            </div>
            <span class="badge bg-light text-dark border px-3 py-2 fw-bold">
                <?= number_format($totalRecords) ?> Rekod Dijumpai
            </span>
        </div>

        <!-- Bar Penapis -->
        <form method="GET" action="dashboard.php" class="row g-2 align-items-center mb-4">
            <input type="hidden" name="page" value="buka_kemaskini">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">

            <!-- Carian -->
            <div class="<?= $activeTab === 'senarai' ? 'col-md-5' : 'col-md-7' ?> col-sm-12">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" name="carian" class="form-control" placeholder="Cari nama pemohon, no. KP, no. telefon, lokasi..." value="<?= htmlspecialchars($carian) ?>">
                </div>
            </div>

            <?php if ($activeTab === 'senarai'): ?>
            <!-- Status Filter -->
            <div class="col-md-3 col-sm-6">
                <select name="status" class="form-select form-select-sm">
                    <option value="Semua" <?= $filterStatus === 'Semua' ? 'selected' : '' ?>>-- Semua Status Permintaan --</option>
                    <option value="Menunggu Kelulusan" <?= $filterStatus === 'Menunggu Kelulusan' ? 'selected' : '' ?>>Menunggu Tindakan</option>
                    <option value="Ditolak" <?= $filterStatus === 'Ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>
            <?php endif; ?>

            <!-- Tahun Filter -->
            <div class="<?= $activeTab === 'senarai' ? 'col-md-2' : 'col-md-3' ?> col-sm-6">
                <select name="tahun" class="form-select form-select-sm">
                    <option value="Semua" <?= ($tahunFilter === '' || $tahunFilter === 'Semua') ? 'selected' : '' ?>>-- Semua Tahun --</option>
                    <?php foreach ($tahunList as $th): ?>
                        <option value="<?= htmlspecialchars($th) ?>" <?= $tahunFilter == $th ? 'selected' : '' ?>>Tahun <?= htmlspecialchars($th) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Butang Tapis & Reset -->
            <div class="col-md-2 col-sm-12 d-flex gap-1">
                <button type="submit" class="btn btn-sm <?= $activeTab === 'sejarah' ? 'btn-primary' : 'btn-success' ?> w-100">
                    <i class="bi bi-funnel"></i> Tapis
                </button>
                <a href="dashboard.php?page=buka_kemaskini&tab=<?= urlencode($activeTab) ?>" class="btn btn-sm btn-outline-secondary" title="Reset Tapisan">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>

        <!-- Jadual Permohonan -->
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size: 13.5px;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th>Maklumat Pemohon</th>
                        <th>Lokasi &amp; Pilihan Petak</th>
                        <th style="max-width: 250px;">Sebab Permohonan Dari Staf</th>
                        <th style="width: 140px;">Status Kelulusan</th>
                        <th style="width: 175px;">Sekatan Maklumat</th>
                        <th style="width: 130px;" class="text-center">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($senaraiPermohonan)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block text-secondary mb-2"></i>
                                Tiada rekod permohonan buka kemas kini bagi tapisan yang dipilih.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($senaraiPermohonan as $idx => $row): ?>
                            <?php 
                                $lockedList = [];
                                if (!empty($row['maklumat_dikunci'])) {
                                    $dec = json_decode($row['maklumat_dikunci'], true);
                                    if (is_array($dec)) $lockedList = $dec;
                                }
                            ?>
                            <tr>
                                <td class="text-center text-muted fw-bold"><?= $offset + $idx + 1 ?></td>
                                <td>
                                    <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($row['nama_penuh']) ?></div>
                                    <div class="text-muted small mt-1">
                                        <i class="bi bi-card-heading text-secondary me-1"></i> <?= htmlspecialchars($row['no_kp'] ?: '-') ?>
                                    </div>
                                    <div class="text-muted small">
                                        <i class="bi bi-telephone text-secondary me-1"></i> <?= htmlspecialchars($row['no_telefon'] ?: '-') ?>
                                        <span class="mx-1">•</span>
                                        <i class="bi bi-envelope text-secondary me-1"></i> <?= htmlspecialchars($row['gmail'] ?: '-') ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($row['lokasi_bazar']) ?></div>
                                    <div class="small text-muted mt-1">
                                        Petak: <span class="badge bg-secondary-subtle text-secondary"><?= htmlspecialchars($row['pilihan_petak'] ?: '1 Petak') ?></span>
                                    </div>
                                    <div class="small text-muted">
                                        Kategori: <span class="fw-medium text-dark"><?= htmlspecialchars($row['kategori_jualan'] ?: '-') ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div style="background: #fffbeb; border: 1px solid #fed7aa; padding: 8px 10px; border-radius: 8px; font-size: 13px; color: #9a3412;">
                                        <i class="bi bi-chat-left-quote-fill me-1 text-warning"></i>
                                        "<?= htmlspecialchars($row['sebab_mohon_kemaskini'] ?: 'Tiada catatan diberikan') ?>"
                                    </div>
                                    <div class="text-muted small mt-1" style="font-size: 11.5px;">
                                        Oleh: <strong><?= htmlspecialchars($row['staf_mohon_kemaskini'] ?: 'Staf') ?></strong>
                                        <br>
                                        Pada: <?= !empty($row['tarikh_mohon_kemaskini']) ? date('d/m/Y H:i A', strtotime($row['tarikh_mohon_kemaskini'])) : '-' ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($row['status_buka_kemaskini'] === 'Menunggu Kelulusan'): ?>
                                        <span class="badge bg-warning text-dark px-2 py-1">
                                            <i class="bi bi-hourglass-split me-1"></i> Menunggu Kelulusan
                                        </span>
                                    <?php elseif ($row['status_buka_kemaskini'] === 'Diluluskan'): ?>
                                        <span class="badge bg-success px-2 py-1">
                                            <i class="bi bi-check-circle-fill me-1"></i> Diluluskan
                                        </span>
                                        <div class="small text-muted mt-1" style="font-size: 11px;">
                                            Oleh: <?= htmlspecialchars($row['diluluskan_oleh_superadmin'] ?: 'Super Admin') ?>
                                            <br>
                                            <?= !empty($row['tarikh_lulus_kemaskini']) ? date('d/m/Y', strtotime($row['tarikh_lulus_kemaskini'])) : '' ?>
                                            <?php if (!empty($row['tarikh_tamat_kemaskini'])): ?>
                                                <?php 
                                                    $isIndivExpired = (new DateTime() > new DateTime($row['tarikh_tamat_kemaskini'])); 
                                                ?>
                                                <div class="mt-1">
                                                    <span class="badge <?= $isIndivExpired ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-success-subtle text-success border border-success-subtle' ?>" style="font-size: 10px;">
                                                        <i class="bi bi-clock<?= $isIndivExpired ? '-history' : '' ?> me-1"></i>
                                                        Tutup: <?= date('d/m/Y h:i A', strtotime($row['tarikh_tamat_kemaskini'])) ?>
                                                        <?= $isIndivExpired ? ' (Tamat)' : '' ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($row['status_buka_kemaskini'] === 'Telah Dikemaskini'): ?>
                                        <span class="badge px-2 py-1" style="background: #6d28d9; color: #fff;">
                                            <i class="bi bi-check2-all me-1"></i> Telah Dikemaskini
                                        </span>
                                        <div class="small text-muted mt-1" style="font-size: 11px;">
                                            Diluluskan: <?= htmlspecialchars($row['diluluskan_oleh_superadmin'] ?: 'Super Admin') ?>
                                            <?php if (!empty($row['tarikh_lulus_kemaskini'])): ?>
                                                <br><?= date('d/m/Y', strtotime($row['tarikh_lulus_kemaskini'])) ?>
                                            <?php endif; ?>
                                            <?php if (!empty($row['tarikh_kemaskini'])): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 10px;">
                                                        <i class="bi bi-pencil-square me-1"></i>
                                                        Dikemaskini: <?= date('d/m/Y h:i A', strtotime($row['tarikh_kemaskini'])) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($row['status'])): ?>
                                                <div class="mt-1">
                                                    <span class="badge bg-light text-dark border" style="font-size: 10px;">
                                                        Status Semasa: <?= htmlspecialchars($row['status']) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($row['status_buka_kemaskini'] === 'Ditolak'): ?>
                                        <span class="badge bg-danger px-2 py-1">
                                            <i class="bi bi-x-circle-fill me-1"></i> Ditolak
                                        </span>
                                        <?php if (!empty($row['catatan_superadmin'])): ?>
                                            <div class="small text-danger mt-1 fst-italic" style="font-size: 11.5px;">
                                                "<?= htmlspecialchars($row['catatan_superadmin']) ?>"
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Tiada</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($lockedList)): ?>
                                        <div class="d-flex flex-wrap">
                                            <?php foreach ($lockedList as $lk): ?>
                                                <span class="badge-lock-tag" title="Maklumat ini dikunci dan tidak boleh diubah oleh peniaga">
                                                    <i class="bi bi-lock-fill"></i> <?= htmlspecialchars($kunciLabelMap[$lk] ?? $lk) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php elseif (in_array($row['status_buka_kemaskini'], ['Diluluskan', 'Telah Dikemaskini'], true)): ?>
                                        <span class="text-muted small fst-italic">Tiada sekatan (Semua medan dibuka)</span>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex flex-column gap-1">
                                        <!-- Butang Luluskan / Tetapkan Sekatan -->
                                        <button type="button" class="btn btn-sm btn-success fw-bold py-1 px-2 text-nowrap" 
                                            onclick='openLulusModal(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                            <i class="bi bi-shield-check me-1"></i> <?= $row['status_buka_kemaskini'] === 'Diluluskan' ? 'Ubah Sekatan' : ($row['status_buka_kemaskini'] === 'Telah Dikemaskini' ? 'Buka Semula' : 'Lulus &amp; Kunci') ?>
                                        </button>

                                        <?php if ($row['status_buka_kemaskini'] === 'Menunggu Kelulusan'): ?>
                                            <!-- Butang Tolak -->
                                            <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2 text-nowrap"
                                                onclick='openTolakModal(<?= (int)$row['id'] ?>, <?= json_encode($row['nama_penuh']) ?>)'>
                                                <i class="bi bi-x-circle me-1"></i> Tolak
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalRecords > 0): ?>
            <?php
                $showFrom = $offset + 1;
                $showTo = min($offset + count($senaraiPermohonan), $totalRecords);
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
            ?>
            <div class="bk-pagination-bar">
                <div class="bk-pagination-info">
                    Menunjukkan <strong><?= number_format($showFrom) ?>–<?= number_format($showTo) ?></strong> daripada <strong><?= number_format($totalRecords) ?></strong> rekod (Halaman <?= $currentPage ?> / <?= $totalPages ?>)
                </div>

                <nav aria-label="Navigasi halaman jadual">
                    <ul class="pagination pagination-sm mb-0 bk-pagination">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $currentPage <= 1 ? '#' : htmlspecialchars($buildPageUrl($currentPage - 1)) ?>" <?= $currentPage <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                <i class="bi bi-chevron-left"></i> Previous
                            </a>
                        </li>

                        <?php if ($startPage > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="<?= htmlspecialchars($buildPageUrl(1)) ?>">1</a>
                            </li>
                            <?php if ($startPage > 2): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($pg = $startPage; $pg <= $endPage; $pg++): ?>
                            <li class="page-item <?= $pg === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars($buildPageUrl($pg)) ?>"><?= $pg ?></a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($endPage < $totalPages): ?>
                            <?php if ($endPage < $totalPages - 1): ?>
                                <li class="page-item disabled"><span class="page-link">...</span></li>
                            <?php endif; ?>
                            <li class="page-item">
                                <a class="page-link" href="<?= htmlspecialchars($buildPageUrl($totalPages)) ?>"><?= $totalPages ?></a>
                            </li>
                        <?php endif; ?>

                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= $currentPage >= $totalPages ? '#' : htmlspecialchars($buildPageUrl($currentPage + 1)) ?>" <?= $currentPage >= $totalPages ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                Next <i class="bi bi-chevron-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- =====================================================
     MODAL KELULUSAN BUKA KEMASKINI & SEKATAN MEDAN
====================================================== -->
<div class="modal fade" id="modalLulusBukaKemaskini" tabindex="-1" aria-labelledby="modalLulusLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold" id="modalLulusLabel">
                    <i class="bi bi-shield-lock-fill me-2"></i> Kelulusan Buka Kemas Kini &amp; Sekatan Maklumat
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="dashboard.php?page=buka_kemaskini&tab=<?= urlencode($activeTab) ?>&p=<?= (int)$currentPage ?>">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="lulus_buka_kemaskini">
                <input type="hidden" name="id" id="lulus_modal_id">

                <div class="modal-body p-4">
                    <!-- Ringkasan Pemohon -->
                    <div class="p-3 bg-light rounded-3 border mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <h6 class="fw-bold text-dark mb-0 fs-6" id="lulus_modal_nama">-</h6>
                                <span class="text-muted small" id="lulus_modal_detail">-</span>
                            </div>
                            <span class="badge bg-primary-subtle text-primary fw-bold" id="lulus_modal_lokasi">-</span>
                        </div>
                        <div class="mt-2 pt-2 border-top text-muted small" id="lulus_modal_sebab_staf">
                            <strong>Sebab Dimohon Staf:</strong> <span class="fst-italic">-</span>
                        </div>
                    </div>

                    <!-- Pilihan Sekatan Maklumat (Locked Fields) -->
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark d-flex align-items-center gap-1 mb-1">
                            <i class="bi bi-lock-fill text-danger"></i>
                            Pilih Maklumat Yang TIDAK BOLEH Diubah Oleh Peniaga (Dikunci):
                        </label>
                        <span class="text-muted small d-block mb-3">
                            Tandakan bahagian yang hendak <strong>dikunci</strong>. Medan yang ditandakan akan dijadikan <em>Readonly / Disabled</em> pada borang peniaga, manakala medan lain bebas dikemas kini.
                        </span>

                        <div class="row g-2">
                            <!-- Lokasi & Petak -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="lokasi_petak" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-geo-alt-fill text-danger me-1"></i> Lokasi Bazar &amp; Pilihan Petak</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Peniaga tidak boleh menukar lokasi bazar atau kuantiti petak.</div>
                                    </div>
                                </label>
                            </div>

                            <!-- Kategori & Jenis Jualan -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="kategori_jualan" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-tag-fill text-danger me-1"></i> Kategori &amp; Jenis Jualan</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Peniaga tidak boleh menukar kategori makanan/minuman yang dipohon.</div>
                                    </div>
                                </label>
                            </div>

                            <!-- Kad Pengenalan -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="dokumen_ic" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-file-earmark-person-fill text-danger me-1"></i> Salinan Kad Pengenalan (IC)</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Kunci fail PDF kad pengenalan pemohon sedia ada.</div>
                                    </div>
                                </label>
                            </div>

                            <!-- Suntikan Tifoid -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="dokumen_suntikan" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-capsule text-danger me-1"></i> Kad / Suntikan Tifoid</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Kunci rekod dan lampiran kad suntikan tifoid pemohon.</div>
                                    </div>
                                </label>
                            </div>

                            <!-- Sijil Pengendali Makanan -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="dokumen_sijil" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-patch-check-fill text-danger me-1"></i> Sijil Kursus Pengendali Makanan</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Kunci sijil kursus pengendali makanan sedia ada.</div>
                                    </div>
                                </label>
                            </div>

                            <!-- SSM / Lesen -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="dokumen_ssm" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-briefcase-fill text-danger me-1"></i> Sijil SSM / Lesen Perniagaan</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Kunci pendaftaran SSM atau lesen perniagaan sedia ada.</div>
                                    </div>
                                </label>
                            </div>

                            <!-- Gambar Pemohon -->
                            <div class="col-md-6">
                                <label class="lock-option-card d-flex align-items-start gap-2 w-100">
                                    <input type="checkbox" name="locked_fields[]" value="gambar_pemohon" class="form-check-input mt-1 lock-checkbox">
                                    <div>
                                        <div class="fw-bold text-dark small"><i class="bi bi-camera-fill text-danger me-1"></i> Gambar Pemohon</div>
                                        <div class="text-muted" style="font-size: 11.5px;">Kunci gambar pemohon daripada ditukar.</div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Penetapan Tempoh & Tarikh Tutup Kemas Kini Khusus Pemohon Ini -->
                    <div class="mb-3 p-3 rounded-3 border" style="background: #f0fdf4; border-color: #bbf7d0 !important;">
                        <label class="form-label fw-bold text-dark d-flex align-items-center gap-1 mb-1" style="font-size: 13.5px;">
                            <i class="bi bi-clock-history text-success"></i>
                            Tetapan Tempoh Tutup Kemas Kini Khusus Pemohon:
                        </label>
                        <span class="text-muted small d-block mb-2" style="font-size: 11.5px;">
                            Super Admin boleh menetapkan tarikh dan masa tutup akhir bagi pemohon ini untuk menghantar pembetulan borang. Peniaga tidak boleh mengemas kini selepas tempoh ini.
                        </span>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-secondary mb-1">Tarikh Tutup:</label>
                                <input type="date" name="tarikh_tamat_kemaskini" id="lulus_modal_tarikh_tamat" class="form-control form-control-sm bg-white border">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-secondary mb-1">Masa Tutup:</label>
                                <input type="time" name="masa_tamat_kemaskini" id="lulus_modal_masa_tamat" class="form-control form-control-sm bg-white border" value="23:59">
                            </div>
                        </div>
                    </div>

                    <!-- Catatan Arahan Untuk Peniaga -->
                    <div class="mb-2">
                        <label class="form-label fw-bold text-dark small">Catatan / Arahan Khusus Kepada Peniaga:</label>
                        <textarea name="catatan_superadmin" id="lulus_modal_catatan" class="form-control" rows="3" placeholder="Contoh: Sila muat naik semula sijil suntikan tifoid yang belum luput sahaja. Maklumat lokasi dan jualan telah dikunci."></textarea>
                        <span class="text-muted small" style="font-size: 11.5px;">Catatan ini akan dipaparkan kepada peniaga di borang kemas kini dan dihantar melalui e-mel notifikasi.</span>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold px-3">
                        <i class="bi bi-check-circle-fill me-1"></i> Luluskan &amp; Buka Kemas Kini
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =====================================================
     MODAL TOLAK PERMOHONAN BUKA KEMASKINI
====================================================== -->
<div class="modal fade" id="modalTolakBukaKemaskini" tabindex="-1" aria-labelledby="modalTolakLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold" id="modalTolakLabel">
                    <i class="bi bi-x-circle-fill me-2"></i> Tolak Permohonan Buka Kemas Kini
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="dashboard.php?page=buka_kemaskini&tab=<?= urlencode($activeTab) ?>&p=<?= (int)$currentPage ?>">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="tolak_buka_kemaskini">
                <input type="hidden" name="id" id="tolak_modal_id">

                <div class="modal-body p-4">
                    <div class="alert alert-warning d-flex align-items-center gap-2 mb-3">
                        <i class="bi bi-exclamation-triangle fs-4 flex-shrink-0"></i>
                        <div class="small">
                            Permintaan staf untuk membuka permohonan <strong id="tolak_modal_nama">-</strong> akan ditolak. Sesi kemas kini peniaga ini akan kekal ditutup.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark small">Nyatakan Sebab Penolakan Permintaan Staf:</label>
                        <textarea name="sebab_tolak" class="form-control" rows="3" placeholder="Contoh: Tempoh pengundian petak telah dijadualkan dan tiada pembetulan dibenarkan." required></textarea>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-bold">
                        <i class="bi bi-x-circle me-1"></i> Ya, Tolak Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openLulusModal(row) {
    document.getElementById('lulus_modal_id').value = row.id;
    document.getElementById('lulus_modal_nama').innerText = row.nama_penuh;
    document.getElementById('lulus_modal_detail').innerText = 'No. KP: ' + (row.no_kp || '-') + ' | Tel: ' + (row.no_telefon || '-');
    document.getElementById('lulus_modal_lokasi').innerText = row.lokasi_bazar + ' (' + (row.pilihan_petak || '1 Petak') + ')';
    document.getElementById('lulus_modal_sebab_staf').innerHTML = '<strong>Sebab Dimohon Staf (' + (row.staf_mohon_kemaskini || 'Staf') + '):</strong> <span class="fst-italic text-dark">"' + (row.sebab_mohon_kemaskini || 'Tiada catatan') + '"</span>';
    
    // Set catatan sedia ada jika ada
    document.getElementById('lulus_modal_catatan').value = row.catatan_superadmin || row.sebab_mohon_kemaskini || '';

    // Set tarikh & masa tamat jika telah wujud atau cadangkan 3 hari dari sekarang
    var inputTarikhTamat = document.getElementById('lulus_modal_tarikh_tamat');
    var inputMasaTamat = document.getElementById('lulus_modal_masa_tamat');
    if (row.tarikh_tamat_kemaskini) {
        var dt = row.tarikh_tamat_kemaskini.split(' ');
        if (dt.length >= 1) inputTarikhTamat.value = dt[0];
        if (dt.length >= 2) inputMasaTamat.value = dt[1].substring(0, 5);
    } else {
        // Cadangan default: 3 hari dari tarikh hari ini jam 23:59
        var defaultDate = new Date();
        defaultDate.setDate(defaultDate.getDate() + 3);
        var yyyy = defaultDate.getFullYear();
        var mm = String(defaultDate.getMonth() + 1).padStart(2, '0');
        var dd = String(defaultDate.getDate()).padStart(2, '0');
        inputTarikhTamat.value = yyyy + '-' + mm + '-' + dd;
        inputMasaTamat.value = '23:59';
    }

    // Reset dan tandakan locked fields sedia ada
    var currentLocked = [];
    if (row.maklumat_dikunci) {
        try {
            currentLocked = JSON.parse(row.maklumat_dikunci) || [];
        } catch(e) {}
    }

    var checkboxes = document.querySelectorAll('.lock-checkbox');
    checkboxes.forEach(function(cb) {
        if (currentLocked.indexOf(cb.value) !== -1) {
            cb.checked = true;
            cb.closest('.lock-option-card').classList.add('active-lock');
        } else {
            cb.checked = false;
            cb.closest('.lock-option-card').classList.remove('active-lock');
        }
    });

    var modal = new bootstrap.Modal(document.getElementById('modalLulusBukaKemaskini'));
    modal.show();
}

function openTolakModal(id, nama) {
    document.getElementById('tolak_modal_id').value = id;
    document.getElementById('tolak_modal_nama').innerText = nama;
    var modal = new bootstrap.Modal(document.getElementById('modalTolakBukaKemaskini'));
    modal.show();
}

// Interaksi visual checkbox kunci & selaraskan badge sidebar dengan kiraan terkini
document.addEventListener('DOMContentLoaded', function() {
    var latestPending = <?= (int)$statMenunggu ?>;
    var sidebarBadge = document.getElementById('sidebarBukaKemaskiniBadge');
    var sidebarLink = document.getElementById('sidebarBukaKemaskiniLink');
    if (latestPending > 0) {
        if (sidebarBadge) {
            sidebarBadge.textContent = latestPending;
            sidebarBadge.setAttribute('title', latestPending + ' permohonan buka kemaskini');
        } else if (sidebarLink) {
            var newBadge = document.createElement('span');
            newBadge.id = 'sidebarBukaKemaskiniBadge';
            newBadge.className = 'badge bg-warning text-dark rounded-pill ms-auto';
            newBadge.style.cssText = 'font-size: 0.72rem; padding: 3px 8px;';
            newBadge.setAttribute('title', latestPending + ' permohonan buka kemaskini');
            newBadge.textContent = latestPending;
            sidebarLink.appendChild(newBadge);
        }
    } else if (sidebarBadge) {
        sidebarBadge.remove();
    }

    var checkboxes = document.querySelectorAll('.lock-checkbox');
    checkboxes.forEach(function(cb) {
        cb.addEventListener('change', function() {
            var card = this.closest('.lock-option-card');
            if (this.checked) {
                card.classList.add('active-lock');
            } else {
                card.classList.remove('active-lock');
            }
        });
    });
});
</script>
