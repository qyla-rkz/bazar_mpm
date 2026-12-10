<?php
/**
 * PENGURUSAN PENTADBIR (ADMIN) - SMART BAZAR@MUAR
 * Membolehkan Super Admin menambah, mengemaskini, dan mengurus akaun Admin.
 */

require_once __DIR__ . '/../api/config.php';

// Semak kebenaran akses (Hanya Super Admin)
requireStaffRole(['Super Admin']);

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$successMsg = '';
$errorMsg = '';

/**
 * Cari id_jabatan berdasarkan nama jabatan (case-insensitive),
 * atau cipta rekod baharu dalam jadual jabatan jika belum wujud.
 */
function resolveOrCreateJabatan($conn, $namaJabatan) {
    $namaJabatan = trim($namaJabatan);
    if ($namaJabatan === '') {
        return 0;
    }

    $stmtFind = $conn->prepare("SELECT id_jabatan FROM jabatan WHERE LOWER(TRIM(nama_jabatan)) = LOWER(?) LIMIT 1");
    if ($stmtFind) {
        $stmtFind->bind_param("s", $namaJabatan);
        $stmtFind->execute();
        $resFind = $stmtFind->get_result();
        if ($row = $resFind->fetch_assoc()) {
            $stmtFind->close();
            return (int)$row['id_jabatan'];
        }
        $stmtFind->close();
    }

    $stmtAdd = $conn->prepare("INSERT INTO jabatan (nama_jabatan) VALUES (?)");
    if ($stmtAdd) {
        $stmtAdd->bind_param("s", $namaJabatan);
        if ($stmtAdd->execute()) {
            $newId = (int)$stmtAdd->insert_id;
            $stmtAdd->close();
            return $newId;
        }
        $stmtAdd->close();
    }

    return 0;
}

// =========================================================
// PROSES TINDAKAN (TAMBAH / KEMASKINI / STATUS / PADAM)
// =========================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errorMsg = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } else {
    $action = $_POST['action'] ?? '';

    // 1. TAMBAH ADMIN
    if ($action === 'tambah_admin') {
        $nama         = trim($_POST['nama'] ?? '');
        $id_staf      = trim($_POST['id_staf'] ?? '');
        $nama_jabatan = trim($_POST['nama_jabatan'] ?? '');
        $jawatan      = trim($_POST['jawatan'] ?? 'Pentadbir Bazar');
        $emel         = trim($_POST['emel'] ?? '');
        $perananInput = trim($_POST['peranan'] ?? 'Staf');
        $peranan      = in_array($perananInput, ['Staf', 'Ketua Jabatan'], true) ? $perananInput : 'Staf';
        $kata_laluan  = $_POST['kata_laluan'] ?? '';
        $status       = 'Aktif';

        if ($emel === '') {
            $cleanStaf = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($id_staf));
            $emel = $cleanStaf . '@mpm.gov.my';
        }

        if ($nama === '' || $id_staf === '' || $nama_jabatan === '' || $kata_laluan === '') {
            $errorMsg = 'Sila lengkapkan semua maklumat wajib (Nama, ID Staf, Jabatan, dan Kata Laluan).';
        } elseif (strlen($kata_laluan) < 6) {
            $errorMsg = 'Kata laluan mestilah sekurang-kurangnya 6 aksara.';
        } else {
            // Semak kewujudan ID Staf
            $stmtCheck = $conn->prepare("SELECT id_pengguna FROM pengguna WHERE id_staf = ? LIMIT 1");
            $stmtCheck->bind_param("s", $id_staf);
            $stmtCheck->execute();
            if ($stmtCheck->get_result()->num_rows > 0) {
                $errorMsg = 'ID Staf "' . htmlspecialchars($id_staf) . '" telah wujud dalam sistem. Sila gunakan ID Staf lain.';
            }
            $stmtCheck->close();

            // Semak kewujudan Emel
            if ($errorMsg === '') {
                $stmtCheckEmel = $conn->prepare("SELECT id_pengguna FROM pengguna WHERE LOWER(emel) = LOWER(?) LIMIT 1");
                $stmtCheckEmel->bind_param("s", $emel);
                $stmtCheckEmel->execute();
                if ($stmtCheckEmel->get_result()->num_rows > 0) {
                    $errorMsg = 'Emel "' . htmlspecialchars($emel) . '" telah digunakan oleh akaun lain. Sila gunakan alamat emel yang berbeza.';
                }
                $stmtCheckEmel->close();
            }

            if ($errorMsg === '') {
                $id_jabatan = resolveOrCreateJabatan($conn, $nama_jabatan);
                if ($id_jabatan <= 0) {
                    $errorMsg = 'Gagal menyimpan maklumat jabatan. Sila cuba lagi.';
                }
            }

            if ($errorMsg === '') {
                $hashPassword = password_hash($kata_laluan, PASSWORD_DEFAULT);

                try {
                    $stmtInsert = $conn->prepare("
                        INSERT INTO pengguna (id_staf, nama, jawatan, emel, kata_laluan, id_jabatan, peranan, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmtInsert->bind_param("sssssiss", $id_staf, $nama, $jawatan, $emel, $hashPassword, $id_jabatan, $peranan, $status);

                    if ($stmtInsert->execute()) {
                        $newAdminId = $stmtInsert->insert_id;
                        logAuditActivity($conn, 'TAMBAH_ADMIN', "Mendaftar {$peranan} baharu: {$nama} ({$id_staf})", $newAdminId);
                        $successMsg = htmlspecialchars($peranan) . ' baharu "' . htmlspecialchars($nama) . '" berjaya didaftarkan ke dalam sistem.';
                    } else {
                        $errorMsg = safeErrorMessage('Ralat pangkalan data semasa mendaftar staf.', $conn->error);
                    }
                    $stmtInsert->close();
                } catch (Throwable $e) {
                    if (stripos($e->getMessage(), 'Duplicate entry') !== false) {
                        $errorMsg = 'ID Staf atau alamat emel tersebut telah wujud dalam sistem. Sila gunakan maklumat yang berbeza.';
                    } else {
                        $errorMsg = safeErrorMessage('Ralat pangkalan data semasa mendaftar staf.', $e->getMessage());
                    }
                }
            }
        }
    }

    // 2. KEMASKINI ADMIN
    elseif ($action === 'kemaskini_admin') {
        $id_pengguna  = (int)($_POST['id_pengguna'] ?? 0);
        $nama         = trim($_POST['nama'] ?? '');
        $id_staf      = trim($_POST['id_staf'] ?? '');
        $nama_jabatan = trim($_POST['nama_jabatan'] ?? '');
        $jawatan      = trim($_POST['jawatan'] ?? '');
        $emel         = trim($_POST['emel'] ?? '');
        $perananInput = trim($_POST['peranan'] ?? 'Staf');
        $peranan      = in_array($perananInput, ['Staf', 'Ketua Jabatan'], true) ? $perananInput : 'Staf';
        $kata_laluan  = $_POST['kata_laluan'] ?? '';
        $status       = 'Aktif';

        if ($id_pengguna <= 0 || $nama === '' || $id_staf === '' || $nama_jabatan === '') {
            $errorMsg = 'Maklumat tidak lengkap. Sila isi semua ruangan wajib.';
        } else {
            if ($emel === '') {
                $cleanStaf = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($id_staf));
                $emel = $cleanStaf . '@mpm.gov.my';
            }

            // Pastikan ID Staf unik (kecuali milik sendiri)
            $stmtCheck = $conn->prepare("SELECT id_pengguna FROM pengguna WHERE id_staf = ? AND id_pengguna != ? LIMIT 1");
            $stmtCheck->bind_param("si", $id_staf, $id_pengguna);
            $stmtCheck->execute();
            if ($stmtCheck->get_result()->num_rows > 0) {
                $errorMsg = 'ID Staf "' . htmlspecialchars($id_staf) . '" telah digunakan oleh akaun lain.';
            }
            $stmtCheck->close();

            // Pastikan Emel unik (kecuali milik sendiri)
            if ($errorMsg === '') {
                $stmtCheckEmel = $conn->prepare("SELECT id_pengguna FROM pengguna WHERE LOWER(emel) = LOWER(?) AND id_pengguna != ? LIMIT 1");
                $stmtCheckEmel->bind_param("si", $emel, $id_pengguna);
                $stmtCheckEmel->execute();
                if ($stmtCheckEmel->get_result()->num_rows > 0) {
                    $errorMsg = 'Emel "' . htmlspecialchars($emel) . '" telah digunakan oleh akaun lain. Sila gunakan alamat emel yang berbeza.';
                }
                $stmtCheckEmel->close();
            }

            if ($errorMsg === '') {
                $id_jabatan = resolveOrCreateJabatan($conn, $nama_jabatan);
                if ($id_jabatan <= 0) {
                    $errorMsg = 'Gagal menyimpan maklumat jabatan. Sila cuba lagi.';
                }
            }

            if ($errorMsg === '') {
                try {
                    if (!empty($kata_laluan)) {
                        if (strlen($kata_laluan) < 6) {
                            $errorMsg = 'Kata laluan baharu mestilah sekurang-kurangnya 6 aksara.';
                        } else {
                            $hashPassword = password_hash($kata_laluan, PASSWORD_DEFAULT);
                            $stmtUpdate = $conn->prepare("
                                UPDATE pengguna
                                SET id_staf = ?, nama = ?, jawatan = ?, emel = ?, kata_laluan = ?, id_jabatan = ?, peranan = ?
                                WHERE id_pengguna = ?
                            ");
                            $stmtUpdate->bind_param("sssssisi", $id_staf, $nama, $jawatan, $emel, $hashPassword, $id_jabatan, $peranan, $id_pengguna);
                            $stmtUpdate->execute();
                            $stmtUpdate->close();
                            logAuditActivity($conn, 'KEMASKINI_ADMIN', "Kemaskini maklumat & kata laluan ({$peranan}): {$nama} ({$id_staf})", $id_pengguna);
                            $successMsg = 'Maklumat dan kata laluan berjaya dikemaskini.';
                        }
                    } else {
                        $stmtUpdate = $conn->prepare("
                            UPDATE pengguna
                            SET id_staf = ?, nama = ?, jawatan = ?, emel = ?, id_jabatan = ?, peranan = ?
                            WHERE id_pengguna = ?
                        ");
                        $stmtUpdate->bind_param("ssssisi", $id_staf, $nama, $jawatan, $emel, $id_jabatan, $peranan, $id_pengguna);
                        $stmtUpdate->execute();
                        $stmtUpdate->close();
                        logAuditActivity($conn, 'KEMASKINI_ADMIN', "Kemaskini maklumat ({$peranan}): {$nama} ({$id_staf})", $id_pengguna);
                        $successMsg = 'Maklumat staf berjaya dikemaskini.';
                    }
                } catch (Throwable $e) {
                    if (stripos($e->getMessage(), 'Duplicate entry') !== false) {
                        $errorMsg = 'ID Staf atau alamat emel tersebut telah digunakan oleh akaun lain.';
                    } else {
                        $errorMsg = safeErrorMessage('Ralat pangkalan data semasa mengemaskini staf.', $e->getMessage());
                    }
                }
            }
        }
    }

    // 3. TUKAR STATUS AKTIF / NYAHAKTIF
    elseif ($action === 'tukar_status') {
        $id_pengguna = (int)($_POST['id_pengguna'] ?? 0);
        $status_baru = ($_POST['status_baru'] ?? '') === 'Aktif' ? 'Aktif' : 'Tidak Aktif';

        if ($id_pengguna === $currentUserId) {
            $errorMsg = 'Anda tidak boleh mengubah status akaun sendiri.';
        } elseif ($id_pengguna > 0) {
            $stmt = $conn->prepare("UPDATE pengguna SET status = ? WHERE id_pengguna = ?");
            $stmt->bind_param("si", $status_baru, $id_pengguna);
            $stmt->execute();
            $stmt->close();
            logAuditActivity($conn, 'TUKAR_STATUS_ADMIN', "Status staf #{$id_pengguna} ditukar kepada {$status_baru}", $id_pengguna);
            $successMsg = 'Status staf berjaya ditukar kepada ' . $status_baru . '.';
        }
    }

    // 4. PADAM PENTADBIR
    elseif ($action === 'padam_admin') {
        $id_pengguna = (int)($_POST['id_pengguna'] ?? 0);

        if ($id_pengguna === $currentUserId) {
            $errorMsg = 'Anda tidak dibenarkan memadam akaun anda sendiri.';
        } elseif ($id_pengguna > 0) {
            try {
                $stmt = $conn->prepare("DELETE FROM pengguna WHERE id_pengguna = ?");
                $stmt->bind_param("i", $id_pengguna);
                $stmt->execute();
                $stmt->close();
                logAuditActivity($conn, 'PADAM_ADMIN', "Akaun staf #{$id_pengguna} dipadam", $id_pengguna);
                $successMsg = 'Akaun staf berjaya dipadam.';
            } catch (Exception $e) {
                // Sekiranya ada foreign key constraints
                $stmt = $conn->prepare("UPDATE pengguna SET status = 'Tidak Aktif' WHERE id_pengguna = ?");
                $stmt->bind_param("i", $id_pengguna);
                $stmt->execute();
                $stmt->close();
                logAuditActivity($conn, 'NYAHAKTIF_ADMIN', "Akaun staf #{$id_pengguna} dinyahaktifkan (ada rekod berkaitan)", $id_pengguna);
                $successMsg = 'Akaun tidak dapat dipadam sepenuhnya kerana mempunyai rekod berkaitan, status telah dinyahaktifkan.';
            }
        }
    }
    }
}

// =========================================================
// DAPATKAN SENARAI JABATAN & ADMIN
// =========================================================

$jabatanList = [];
$resJab = $conn->query("SELECT id_jabatan, nama_jabatan FROM jabatan ORDER BY nama_jabatan ASC");
if ($resJab) {
    while ($j = $resJab->fetch_assoc()) {
        $jabatanList[] = $j;
    }
}

$search = trim($_GET['carian'] ?? '');
$filterJabatan = (int)($_GET['jabatan'] ?? 0);
$filterPeranan = trim($_GET['peranan'] ?? '');

$query = "
    SELECT 
        p.id_pengguna,
        p.id_staf,
        p.nama,
        p.jawatan,
        p.emel,
        p.id_jabatan,
        p.peranan,
        p.status,
        p.gambar,
        p.tarikh_dicipta,
        j.nama_jabatan
    FROM pengguna p
    LEFT JOIN jabatan j ON p.id_jabatan = j.id_jabatan
    WHERE p.peranan IN ('Staf', 'Ketua Jabatan')
";

$params = [];
$types = "";

if ($search !== '') {
    $query .= " AND (p.nama LIKE ? OR p.id_staf LIKE ? OR p.emel LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}

if ($filterJabatan > 0) {
    $query .= " AND p.id_jabatan = ?";
    $params[] = $filterJabatan;
    $types .= "i";
}

if (in_array($filterPeranan, ['Staf', 'Ketua Jabatan'], true)) {
    $query .= " AND p.peranan = ?";
    $params[] = $filterPeranan;
    $types .= "s";
}

$query .= " ORDER BY FIELD(p.peranan, 'Ketua Jabatan', 'Staf'), p.id_pengguna DESC";

$stmtList = $conn->prepare($query);
if (!empty($params)) {
    $stmtList->bind_param($types, ...$params);
}
$stmtList->execute();
$adminList = $stmtList->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtList->close();

// Kira statistik staf & ketua jabatan
$totalAdmins = count($adminList);
$activeAdmins = 0;
$totalKetuaJabatan = 0;
$totalStafBiasa = 0;
foreach ($adminList as $a) {
    if ($a['status'] === 'Aktif') $activeAdmins++;
    if (($a['peranan'] ?? '') === 'Ketua Jabatan') {
        $totalKetuaJabatan++;
    } else {
        $totalStafBiasa++;
    }
}
$inactiveAdmins = $totalAdmins - $activeAdmins;
?>

<style>
    .urus-admin-wrap {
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
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-bottom: 25px;
    }

    .admin-stat-card {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 14px;
        padding: 16px 20px;
        display: flex;
        align-items: center;
        gap: 15px;
        box-shadow: 0 4px 14px rgba(38, 59, 58, 0.04);
    }

    .admin-stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
    }

    .admin-stat-icon.teal { background: #dff3ef; color: #168c7e; }
    .admin-stat-icon.green { background: #ddf5e7; color: #219653; }
    .admin-stat-icon.orange { background: #fff1d6; color: #d99000; }

    .admin-stat-info .num {
        font-size: 22px;
        font-weight: 800;
        color: #263b3a;
        line-height: 1.2;
    }

    .admin-stat-info .lbl {
        font-size: 12px;
        color: #71807e;
        font-weight: 600;
    }

    .panel-card {
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 4px 16px rgba(38, 59, 58, 0.04);
        margin-bottom: 25px;
    }

    .btn-action-teal {
        background: #2F8178;
        color: #ffffff;
        border: none;
        padding: 10px 18px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 14px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s ease;
        cursor: pointer;
    }

    .btn-action-teal:hover {
        background: #256a62;
        color: #ffffff;
    }

    .filter-bar {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        align-items: center;
        margin-bottom: 20px;
    }

    .filter-bar input, .filter-bar select {
        border: 1px solid #dce6e4;
        border-radius: 8px;
        padding: 8px 14px;
        font-size: 13px;
        color: #263b3a;
        background: #fbfdfc;
    }

    .filter-bar input:focus, .filter-bar select:focus {
        border-color: #2F8178;
        outline: none;
        box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.1);
    }

    .admin-table-wrap {
        overflow-x: auto;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
    }

    .admin-table {
        width: 100%;
        min-width: 980px;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 13.5px;
    }

    .admin-table thead th {
        background: #F8FAFC;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 14px 16px;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .admin-table tbody td {
        padding: 14px 16px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #1e293b;
    }

    .admin-table tbody tr:last-child td {
        border-bottom: none;
    }

    .admin-table tbody tr:hover {
        background: #f8fafc;
    }

    .staf-badge {
        font-weight: 700;
        color: #0f766e;
        background: #f0fdfa;
        padding: 4px 10px;
        border-radius: 7px;
        border: 1px solid #ccfbf1;
        display: inline-block;
        font-size: 13px;
        letter-spacing: 0.3px;
    }

    .badge-status-aktif {
        background: #dcfce7;
        color: #15803d;
        border: 1px solid #bbf7d0;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }

    .badge-status-inaktif {
        background: #fee2e2;
        color: #b91c1c;
        border: 1px solid #fecaca;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }

    .action-btn-group {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        flex-wrap: nowrap;
        white-space: nowrap;
    }

    .btn-tbl {
        padding: 6px 11px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 600;
        border: 1px solid transparent;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        text-decoration: none;
        transition: all 0.15s ease;
        white-space: nowrap;
        height: 32px;
        box-sizing: border-box;
    }

    .btn-tbl-edit {
        background: #e0f2fe;
        color: #0369a1;
        border-color: #bae6fd;
    }
    .btn-tbl-edit:hover { 
        background: #bae6fd; 
        color: #0284c7; 
        transform: translateY(-1px);
    }

    .btn-tbl-toggle {
        background: #fef3c7;
        color: #b45309;
        border-color: #fde68a;
    }
    .btn-tbl-toggle:hover { 
        background: #fde68a; 
        transform: translateY(-1px);
    }

    .btn-tbl-del {
        background: #fee2e2;
        color: #b91c1c;
        border-color: #fecaca;
        width: 32px;
        padding: 0;
    }
    .btn-tbl-del:hover { 
        background: #fecaca; 
        color: #991b1b;
        transform: translateY(-1px);
    }

    .modal-backdrop-custom {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(4px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 1050;
        padding: 20px;
    }

    .modal-backdrop-custom.show {
        display: flex;
    }

    .modal-box {
        background: #ffffff;
        border-radius: 18px;
        width: 100%;
        max-width: 600px;
        box-shadow: 0 20px 45px rgba(0,0,0,0.2);
        overflow: visible;
        animation: modalFadeIn 0.25s ease-out;
    }

    @keyframes modalFadeIn {
        from { opacity: 0; transform: translateY(-15px) scale(0.97); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .modal-header-styled {
        padding: 20px 24px;
        background: #F4F8F7;
        border-bottom: 1px solid #DCE6E4;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-radius: 18px 18px 0 0;
    }

    .modal-header-styled h4 {
        margin: 0;
        font-size: 18px;
        font-weight: 700;
        color: #164e47;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .modal-close-btn {
        background: transparent;
        border: none;
        font-size: 22px;
        color: #71807e;
        cursor: pointer;
        line-height: 1;
    }

    .modal-body-styled {
        padding: 24px;
        overflow: visible;
        border-radius: 0 0 18px 18px;
    }

    /* Custom Dropdown Tanpa Scroll */
    .custom-select-container {
        position: relative;
        width: 100%;
    }

    .custom-select-trigger {
        width: 100%;
        padding: 10px 14px;
        border: 1px solid #dce6e4;
        border-radius: 9px;
        font-size: 14px;
        background: #ffffff;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: border-color 0.2s, box-shadow 0.2s;
        box-sizing: border-box;
        user-select: none;
    }

    .custom-select-trigger:hover {
        border-color: #2F8178;
    }

    .custom-select-container.open .custom-select-trigger {
        border-color: #2F8178;
        box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.12);
    }

    .custom-select-trigger i {
        font-size: 12px;
        color: #71807e;
        transition: transform 0.2s ease;
    }

    .custom-select-container.open .custom-select-trigger i {
        transform: rotate(180deg);
    }

    .custom-select-menu {
        display: none;
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid #dce6e4;
        border-radius: 10px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        z-index: 1050;
        max-height: 200px;
        overflow-y: auto;
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }

    .custom-select-menu::-webkit-scrollbar {
        width: 5px;
    }

    .custom-select-menu::-webkit-scrollbar-track {
        background: transparent;
    }

    .custom-select-menu::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 10px;
    }

    .custom-select-menu::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }

    .custom-select-container.open .custom-select-menu {
        display: block;
    }

    .custom-select-option {
        padding: 8px 14px;
        font-size: 13px;
        color: #263b3a;
        cursor: pointer;
        transition: background 0.15s, color 0.15s;
        border-bottom: 1px solid #f1f5f4;
    }

    .custom-select-option:last-child {
        border-bottom: none;
    }

    .custom-select-option:hover {
        background: #f0fdf4;
        color: #164e47;
        font-weight: 600;
    }

    .custom-select-option.selected {
        background: #e6f4f2;
        color: #2F8178;
        font-weight: 700;
    }

    .form-group-custom {
        margin-bottom: 16px;
    }

    .form-group-custom label {
        display: block;
        margin-bottom: 6px;
        font-size: 13px;
        font-weight: 600;
        color: #374151;
    }

    .form-group-custom .req {
        color: #dc2626;
    }

    .form-group-custom input, .form-group-custom select {
        width: 100%;
        padding: 10px 14px;
        border: 1px solid #dce6e4;
        border-radius: 9px;
        font-size: 14px;
        box-sizing: border-box;
    }

    .form-group-custom input:focus, .form-group-custom select:focus {
        border-color: #2F8178;
        outline: none;
        box-shadow: 0 0 0 3px rgba(47, 129, 120, 0.12);
    }

    /* Sembunyikan ikon mata bawaan pelayar (Microsoft Edge & IE) */
    input[type="password"]::-ms-reveal,
    input[type="password"]::-ms-clear {
        display: none !important;
        width: 0 !important;
        height: 0 !important;
    }

    .password-input-group {
        position: relative;
    }

    .password-input-group input {
        padding-right: 42px;
    }

    .password-toggle-icon {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #71807e;
        cursor: pointer;
        font-size: 16px;
    }
</style>

<div class="urus-admin-wrap">

    <!-- Header Box -->
    <div class="page-header-box">
        <div>
            <h2>Pengurusan Staf &amp; Ketua Jabatan</h2>
            <p>Daftar akaun Staf dan Ketua Jabatan, kemaskini maklumat, dan kawal status capaian dalam sistem.</p>
        </div>
        <div>
            <button type="button" class="btn-action-teal" onclick="openTambahModal()">
                <i class="bi bi-person-plus-fill"></i>
                Tambah Staf / Ketua Jabatan
            </button>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if ($successMsg !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>
            <?= htmlspecialchars($successMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <?= htmlspecialchars($errorMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistik Badges -->
    <div class="stat-badge-grid">
        <div class="admin-stat-card">
            <div class="admin-stat-icon teal">
                <i class="bi bi-people-fill"></i>
            </div>
            <div class="admin-stat-info">
                <div class="num"><?= $totalAdmins ?></div>
                <div class="lbl">Jumlah Berdaftar</div>
            </div>
        </div>

        <div class="admin-stat-card">
            <div class="admin-stat-icon" style="background: #ede9fe; color: #6d28d9;">
                <i class="bi bi-person-badge-fill"></i>
            </div>
            <div class="admin-stat-info">
                <div class="num"><?= $totalKetuaJabatan ?></div>
                <div class="lbl">Ketua Jabatan</div>
            </div>
        </div>

        <div class="admin-stat-card">
            <div class="admin-stat-icon green">
                <i class="bi bi-person-check-fill"></i>
            </div>
            <div class="admin-stat-info">
                <div class="num"><?= $totalStafBiasa ?></div>
                <div class="lbl">Staf</div>
            </div>
        </div>
    </div>

    <!-- Panel Utama Senarai Admin -->
    <div class="panel-card">
        <!-- Filter & Search Bar -->
        <form method="GET" action="dashboard.php" class="filter-bar">
            <input type="hidden" name="page" value="urus_admin">

            <div style="flex: 1; min-width: 200px;">
                <input type="text" name="carian" placeholder="Cari nama, ID staf atau emel..." value="<?= htmlspecialchars($search) ?>" class="w-100">
            </div>

            <div>
                <select name="peranan" onchange="this.form.submit()">
                    <option value="">-- Semua Peranan --</option>
                    <option value="Ketua Jabatan" <?= $filterPeranan === 'Ketua Jabatan' ? 'selected' : '' ?>>Ketua Jabatan</option>
                    <option value="Staf" <?= $filterPeranan === 'Staf' ? 'selected' : '' ?>>Staf</option>
                </select>
            </div>

            <div>
                <select name="jabatan" onchange="this.form.submit()">
                    <option value="0">-- Semua Jabatan --</option>
                    <?php foreach ($jabatanList as $j): ?>
                        <option value="<?= $j['id_jabatan'] ?>" <?= $filterJabatan === (int)$j['id_jabatan'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($j['nama_jabatan']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <button type="submit" class="btn btn-sm btn-outline-secondary px-3">
                    <i class="bi bi-search me-1"></i> Cari
                </button>
                <?php if ($search !== '' || $filterJabatan > 0 || $filterPeranan !== ''): ?>
                    <a href="dashboard.php?page=urus_admin" class="btn btn-sm btn-light px-2">Set Semula</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Jadual Admin -->
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">Bil.</th>
                        <th style="width: 120px;">ID Staf</th>
                        <th style="min-width: 190px;">Nama Staf</th>
                        <th style="width: 145px; text-align: center;">Peranan</th>
                        <th style="min-width: 200px;">Jabatan</th>
                        <th style="min-width: 190px;">Jawatan / Emel</th>
                        <th style="width: 115px; text-align: center;">Status</th>
                        <th style="text-align: center; width: 200px;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($adminList)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-people fs-1 d-block mb-2 text-secondary"></i>
                                Tiada rekod staf / ketua jabatan dijumpai.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($adminList as $idx => $adm): ?>
                            <tr>
                                <td style="text-align: center; color: #64748b; font-weight: 600;"><?= $idx + 1 ?></td>
                                <td>
                                    <span class="staf-badge"><?= htmlspecialchars($adm['id_staf']) ?></span>
                                </td>
                                <td>
                                    <?php
                                    $admGambarRaw = trim((string)($adm['gambar'] ?? ''));
                                    $admGambarClean = ltrim(str_replace('\\', '/', $admGambarRaw), '/');
                                    $admHasImg = ($admGambarClean !== '' && file_exists(__DIR__ . '/../' . $admGambarClean));
                                    $admInitial = strtoupper(mb_substr(trim((string)($adm['nama'] ?? 'S')), 0, 1));
                                    $admAvatarBg = (($adm['peranan'] ?? '') === 'Ketua Jabatan') ? '#ede9fe' : '#e6f4f2';
                                    $admAvatarColor = (($adm['peranan'] ?? '') === 'Ketua Jabatan') ? '#6d28d9' : '#0f766e';
                                    ?>
                                    <div style="display: flex; align-items: center; gap: 11px;">
                                        <?php if ($admHasImg): ?>
                                            <img src="../<?= htmlspecialchars($admGambarClean, ENT_QUOTES, 'UTF-8') ?>"
                                                 alt="<?= htmlspecialchars($adm['nama'], ENT_QUOTES, 'UTF-8') ?>"
                                                 style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; border: 2px solid #e2e8f0; flex-shrink: 0; background: #f8fafc;"
                                                 onerror="this.style.display='none'; if(this.nextElementSibling) this.nextElementSibling.style.display='flex';">
                                            <div style="display: none; width: 40px; height: 40px; border-radius: 50%; background: <?= $admAvatarBg ?>; color: <?= $admAvatarColor ?>; font-weight: 800; font-size: 15px; align-items: center; justify-content: center; flex-shrink: 0; border: 1.5px solid #e2e8f0;">
                                                <?= htmlspecialchars($admInitial, ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php else: ?>
                                            <div style="display: flex; width: 40px; height: 40px; border-radius: 50%; background: <?= $admAvatarBg ?>; color: <?= $admAvatarColor ?>; font-weight: 800; font-size: 15px; align-items: center; justify-content: center; flex-shrink: 0; border: 1.5px solid #e2e8f0;">
                                                <?= htmlspecialchars($admInitial, ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-weight: 700; color: #0f172a; font-size: 14px;"><?= htmlspecialchars($adm['nama']) ?></div>
                                            <div style="font-size: 11.5px; color: #64748b; margin-top: 3px; display: inline-flex; align-items: center; gap: 4px;">
                                                <i class="bi bi-calendar-event text-muted"></i> Didaftar: <?= date('d/m/Y', strtotime($adm['tarikh_dicipta'])) ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td style="text-align: center;">
                                    <?php if (($adm['peranan'] ?? '') === 'Ketua Jabatan'): ?>
                                        <span style="display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:20px; font-size:12px; font-weight:700; background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe;">
                                            <i class="bi bi-shield-check"></i> Ketua Jabatan
                                        </span>
                                    <?php else: ?>
                                        <span style="display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:20px; font-size:12px; font-weight:700; background:#e0f2fe; color:#0369a1; border:1px solid #bae6fd;">
                                            <i class="bi bi-person-fill"></i> Staf
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-weight: 500; color: #334155;">
                                        <i class="bi bi-building me-1 text-muted"></i>
                                        <?= htmlspecialchars($adm['nama_jabatan'] ?? '-') ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: #1e293b;"><?= htmlspecialchars($adm['jawatan'] ?: 'Pentadbir') ?></div>
                                    <div style="font-size: 12px; color: #64748b; margin-top: 2px;">
                                        <i class="bi bi-envelope me-1 text-muted"></i><?= htmlspecialchars($adm['emel'] ?: '-') ?>
                                    </div>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($adm['status'] === 'Aktif'): ?>
                                        <span class="badge-status-aktif">
                                            <i class="bi bi-check-circle-fill"></i> Aktif
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-status-inaktif">
                                            <i class="bi bi-x-circle-fill"></i> Tidak Aktif
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <div class="action-btn-group">
                                        <!-- Edit -->
                                        <button type="button" class="btn-tbl btn-tbl-edit" 
                                            onclick="openEditModal(<?= htmlspecialchars(json_encode($adm)) ?>)"
                                            title="Edit Maklumat Admin">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </button>

                                        <!-- Padam -->
                                        <form method="POST" class="d-inline m-0 p-0" 
                                            onsubmit="return confirm('AMARAN: Adakah anda pasti mahu memadam akaun admin <?= htmlspecialchars($adm['nama']) ?>? Tindakan ini tidak boleh diundur.');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="padam_admin">
                                            <input type="hidden" name="id_pengguna" value="<?= $adm['id_pengguna'] ?>">
                                            <button type="submit" class="btn-tbl btn-tbl-del" title="Padam Akaun Admin">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- =========================================================
     MODAL TAMBAH ADMIN
========================================================== -->
<div class="modal-backdrop-custom" id="modalTambahAdmin">
    <div class="modal-box">
        <div class="modal-header-styled">
            <h4><i class="bi bi-person-plus-fill"></i> Tambah Staf / Ketua Jabatan</h4>
            <button type="button" class="modal-close-btn" onclick="closeTambahModal()">&times;</button>
        </div>
        <div class="modal-body-styled">
            <form method="POST" id="formTambahAdmin">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="tambah_admin">

                <div class="form-group-custom">
                    <label>Peranan <span class="req">*</span></label>
                    <select name="peranan" id="tambah_peranan" required>
                        <option value="Staf">Staf</option>
                        <option value="Ketua Jabatan">Ketua Jabatan</option>
                    </select>
                </div>

                <div class="form-group-custom">
                    <label>Nama Penuh <span class="req">*</span></label>
                    <input type="text" name="nama" required placeholder="Contoh: Mohd Firdaus bin Ramli">
                </div>

                <div class="row">
                    <div class="col-md-6 form-group-custom">
                        <label>ID Staf / Staff ID <span class="req">*</span></label>
                        <input type="text" name="id_staf" required placeholder="Contoh: ADM_ICT01">
                        <small class="text-muted" style="font-size: 11px;">Digunakan untuk log masuk sistem.</small>
                    </div>

                    <div class="col-md-6 form-group-custom">
                        <label>Jabatan <span class="req">*</span></label>
                        <input type="text" name="nama_jabatan" id="input_tambah_jabatan" required placeholder="Contoh: Jabatan Kesihatan dan Pelesenan">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group-custom">
                        <label>Jawatan</label>
                        <input type="text" name="jawatan" placeholder="Contoh: Penolong Pegawai Pentadbir">
                    </div>

                    <div class="col-md-6 form-group-custom">
                        <label>Emel Rasmi</label>
                        <input type="email" name="emel" placeholder="Contoh: admin@mpm.gov.my">
                    </div>
                </div>

                <div class="form-group-custom">
                    <label>Kata Laluan <span class="req">*</span></label>
                    <div class="password-input-group">
                        <input type="password" name="kata_laluan" id="tambah_pwd" required minlength="6" placeholder="Min. 6 aksara">
                        <i class="bi bi-eye password-toggle-icon" onclick="togglePwdVisibility('tambah_pwd', this)"></i>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4 pt-2 border-top">
                    <button type="button" class="btn btn-secondary px-3" onclick="closeTambahModal()">Batal</button>
                    <button type="submit" class="btn-action-teal px-4">
                        <i class="bi bi-save me-1"></i> Simpan Admin
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =========================================================
     MODAL EDIT ADMIN
========================================================== -->
<div class="modal-backdrop-custom" id="modalEditAdmin">
    <div class="modal-box">
        <div class="modal-header-styled">
            <h4><i class="bi bi-pencil-square"></i> Kemaskini Maklumat Staf / Ketua Jabatan</h4>
            <button type="button" class="modal-close-btn" onclick="closeEditModal()">&times;</button>
        </div>
        <div class="modal-body-styled">
            <form method="POST" id="formEditAdmin">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="kemaskini_admin">
                <input type="hidden" name="id_pengguna" id="edit_id_pengguna">

                <div class="form-group-custom">
                    <label>Peranan <span class="req">*</span></label>
                    <select name="peranan" id="edit_peranan" required>
                        <option value="Staf">Staf</option>
                        <option value="Ketua Jabatan">Ketua Jabatan</option>
                    </select>
                </div>

                <div class="form-group-custom">
                    <label>Nama Penuh <span class="req">*</span></label>
                    <input type="text" name="nama" id="edit_nama" required>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group-custom">
                        <label>ID Staf / Staff ID <span class="req">*</span></label>
                        <input type="text" name="id_staf" id="edit_id_staf" required>
                    </div>

                    <div class="col-md-6 form-group-custom">
                        <label>Jabatan <span class="req">*</span></label>
                        <input type="text" name="nama_jabatan" id="edit_nama_jabatan" required placeholder="Contoh: Jabatan Kesihatan dan Pelesenan">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group-custom">
                        <label>Jawatan</label>
                        <input type="text" name="jawatan" id="edit_jawatan">
                    </div>

                    <div class="col-md-6 form-group-custom">
                        <label>Emel Rasmi</label>
                        <input type="email" name="emel" id="edit_emel">
                    </div>
                </div>

                <div class="form-group-custom">
                    <label>Kata Laluan Baharu</label>
                    <div class="password-input-group">
                        <input type="password" name="kata_laluan" id="edit_pwd" minlength="6" placeholder="Biarkan kosong jika tidak ubah">
                        <i class="bi bi-eye password-toggle-icon" onclick="togglePwdVisibility('edit_pwd', this)"></i>
                    </div>
                    <small class="text-muted" style="font-size: 11px;">Isi hanya jika ingin menetapkan kata laluan baharu.</small>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4 pt-2 border-top">
                    <button type="button" class="btn btn-secondary px-3" onclick="closeEditModal()">Batal</button>
                    <button type="submit" class="btn-action-teal px-4">
                        <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openTambahModal() {
    const form = document.getElementById('formTambahAdmin');
    if (form) form.reset();
    document.getElementById('modalTambahAdmin').classList.add('show');
}

function closeTambahModal() {
    document.getElementById('modalTambahAdmin').classList.remove('show');
}

function openEditModal(admin) {
    document.getElementById('edit_id_pengguna').value = admin.id_pengguna;
    document.getElementById('edit_peranan').value = (admin.peranan === 'Ketua Jabatan') ? 'Ketua Jabatan' : 'Staf';
    document.getElementById('edit_nama').value = admin.nama;
    document.getElementById('edit_id_staf').value = admin.id_staf;
    document.getElementById('edit_nama_jabatan').value = admin.nama_jabatan || '';
    document.getElementById('edit_jawatan').value = admin.jawatan || '';
    document.getElementById('edit_emel').value = admin.emel || '';
    document.getElementById('edit_pwd').value = '';

    document.getElementById('modalEditAdmin').classList.add('show');
}

function closeEditModal() {
    document.getElementById('modalEditAdmin').classList.remove('show');
}

function togglePwdVisibility(inputId, iconEl) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        iconEl.classList.remove('bi-eye');
        iconEl.classList.add('bi-eye-slash');
    } else {
        input.type = 'password';
        iconEl.classList.remove('bi-eye-slash');
        iconEl.classList.add('bi-eye');
    }
}

// Tutup modal bila klik di luar
document.addEventListener('click', function(e) {
    const tambahM = document.getElementById('modalTambahAdmin');
    const editM = document.getElementById('modalEditAdmin');
    if (e.target === tambahM) closeTambahModal();
    if (e.target === editM) closeEditModal();
});

// Validasi ruangan jabatan sebelum hantar borang
document.getElementById('formTambahAdmin').addEventListener('submit', function(e) {
    const jabInput = document.getElementById('input_tambah_jabatan');
    if (!jabInput || !jabInput.value.trim()) {
        e.preventDefault();
        alert('Sila masukkan nama Jabatan.');
        if (jabInput) jabInput.focus();
        return false;
    }
});

document.getElementById('formEditAdmin').addEventListener('submit', function(e) {
    const jabInput = document.getElementById('edit_nama_jabatan');
    if (!jabInput || !jabInput.value.trim()) {
        e.preventDefault();
        alert('Sila masukkan nama Jabatan.');
        if (jabInput) jabInput.focus();
        return false;
    }
});
</script>
