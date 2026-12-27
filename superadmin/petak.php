<?php
/*
|--------------------------------------------------------------------------
| PENGURUS PETAK - MPM BAZAR RAMADAN
|--------------------------------------------------------------------------
| Database : Bazar Ramadan
| Connection: mysqli ($conn)
| Admin session: user_staf
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../api/config.php';

/* =========================================================
   SEMAK SUPER ADMIN LOGIN (RBAC)
========================================================= */

requireStaffRole(['Super Admin']);
if (empty($_SESSION['user_staf']) && !empty($_SESSION['id_staf'])) {
    $_SESSION['user_staf'] = $_SESSION['id_staf'];
}

/* =========================================================
   HELPER
========================================================= */

if (!function_exists('petak_h')) {
    function petak_h($value)
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

$successMessage = '';
$errorMessage = '';

$currentYear = (int) date('Y');

/* =========================================================
   CHECK DATABASE CONNECTION
========================================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit('Sambungan database tidak ditemui. ' .
        'Sila semak config.php dan nama pemboleh ubah sambungan.');
}

/* Dapatkan tahun sesi aktif sebagai nilai lalai */
$defaultActiveYear = $currentYear;
$chkActiveYear = $conn->query("
    SELECT tahun
    FROM tetapan_permohonan
    ORDER BY
        CASE WHEN status = 'Aktif' AND NOW() BETWEEN CONCAT(tarikh_mula, ' ', masa_mula) AND CONCAT(tarikh_tutup, ' ', masa_tutup) THEN 1
             WHEN status = 'Aktif' AND NOW() < CONCAT(tarikh_mula, ' ', masa_mula) THEN 2
             WHEN status = 'Aktif' THEN 3
             ELSE 4 END ASC,
        tahun DESC
    LIMIT 1
");
if ($chkActiveYear && $chkActiveYear->num_rows > 0) {
    $activeYearRow = $chkActiveYear->fetch_assoc();
    if (!empty($activeYearRow['tahun'])) {
        $defaultActiveYear = (int) $activeYearRow['tahun'];
    }
}

$selectedYear = isset($_GET['tahun'])
    ? (int) $_GET['tahun']
    : $defaultActiveYear;

if ($selectedYear < 2000 || $selectedYear > 2155) {
    $selectedYear = $defaultActiveYear;
}

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION['petak_csrf'])) {
    $_SESSION['petak_csrf'] = bin2hex(random_bytes(32));
}

/* =========================================================
   HANDLE FORM SUBMISSION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['petak_csrf'], $token)
    ) {
        $errorMessage = 'Permintaan tidak sah. Sila cuba semula.';
    } else {

        $action = $_POST['action'] ?? '';

        try {

            /* =============================================
               1. TAMBAH LOKASI BAHARU
            ============================================= */

            if ($action === 'tambah_lokasi') {

                $namaLokasi = trim(
                    $_POST['nama_lokasi'] ?? ''
                );

                if ($namaLokasi === '') {
                    throw new Exception(
                        'Sila masukkan nama lokasi.'
                    );
                }

                if (mb_strlen($namaLokasi) > 255) {
                    throw new Exception(
                        'Nama lokasi tidak boleh melebihi 255 aksara.'
                    );
                }

                $stmt = $conn->prepare(
                    "INSERT INTO lokasi_bazar
                        (nama_lokasi, bil_petak_mpm, aktif)
                     VALUES (?, 0, 1)"
                );

                $stmt->bind_param('s', $namaLokasi);
                $stmt->execute();
                $stmt->close();

                $successMessage =
                    'Lokasi baharu berjaya ditambah. ' .
                    'Sila tetapkan jumlah petak mengikut tahun.';
            }

            /* =============================================
               2. KEMASKINI NAMA LOKASI
            ============================================= */ elseif ($action === 'kemaskini_lokasi') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                $namaLokasi = trim(
                    $_POST['nama_lokasi'] ?? ''
                );

                if ($lokasiID <= 0 || $namaLokasi === '') {
                    throw new Exception(
                        'Maklumat lokasi tidak lengkap.'
                    );
                }

                if (mb_strlen($namaLokasi) > 255) {
                    throw new Exception(
                        'Nama lokasi tidak boleh melebihi 255 aksara.'
                    );
                }

                $stmt = $conn->prepare(
                    "UPDATE lokasi_bazar
                     SET nama_lokasi = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'si',
                    $namaLokasi,
                    $lokasiID
                );

                $stmt->execute();

                if ($stmt->affected_rows < 0) {
                    throw new Exception(
                        'Gagal mengemaskini lokasi.'
                    );
                }

                $stmt->close();

                $successMessage =
                    'Nama lokasi berjaya dikemaskini.';
            }

            /* =============================================
               3. PADAM / DELETE LOKASI
            ============================================= */ elseif ($action === 'padam_lokasi' || $action === 'delete_lokasi') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                if ($lokasiID <= 0) {
                    throw new Exception(
                        'Maklumat lokasi tidak sah.'
                    );
                }

                // Semak jika lokasi digunakan dalam permohonan peniaga
                $chkApp = $conn->prepare(
                    "SELECT COUNT(*) AS total FROM permohonan_bazar WHERE lokasi_id = ?"
                );
                $chkApp->bind_param('i', $lokasiID);
                $chkApp->execute();
                $appRes = $chkApp->get_result()->fetch_assoc();
                $appCount = (int) ($appRes['total'] ?? 0);
                $chkApp->close();

                if ($appCount > 0) {
                    throw new Exception(
                        "Lokasi ini tidak boleh dipadam kerana terdapat {$appCount} permohonan peniaga yang menggunakan tapak lokasi ini."
                    );
                }

                // Padam rekod kuota tahunan petak berkaitan
                $delPetak = $conn->prepare(
                    "DELETE FROM petak_tahunan WHERE lokasi_id = ?"
                );
                $delPetak->bind_param('i', $lokasiID);
                $delPetak->execute();
                $delPetak->close();

                // Padam lokasi bazar
                $delLok = $conn->prepare(
                    "DELETE FROM lokasi_bazar WHERE id = ?"
                );
                $delLok->bind_param('i', $lokasiID);
                $delLok->execute();

                if ($delLok->affected_rows < 1) {
                    throw new Exception('Gagal memadam lokasi atau lokasi tidak dijumpai.');
                }
                $delLok->close();

                $successMessage = 'Lokasi dan kuota petak berkaitan telah berjaya dipadam.';

            } /* =============================================
               3B. AKTIF / NYAH AKTIF LOKASI (LEGACY FALLBACK)
            ============================================= */ elseif ($action === 'status_lokasi') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                $statusBaru = (int) (
                    $_POST['status_baru'] ?? 0
                );

                if (
                    $lokasiID <= 0 ||
                    !in_array($statusBaru, [0, 1], true)
                ) {
                    throw new Exception(
                        'Maklumat status lokasi tidak sah.'
                    );
                }

                $stmt = $conn->prepare(
                    "UPDATE lokasi_bazar
                     SET aktif = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'ii',
                    $statusBaru,
                    $lokasiID
                );

                $stmt->execute();
                $stmt->close();

                $successMessage = $statusBaru === 1
                    ? 'Lokasi berjaya diaktifkan.'
                    : 'Lokasi berjaya dinyahaktifkan.';
            }

            /* =============================================
               4. SIMPAN KUOTA TAHUNAN & KATEGORI
            ============================================= */ elseif ($action === 'simpan_petak') {

                $lokasiID = (int) (
                    $_POST['lokasi_id'] ?? 0
                );

                $tahun = (int) (
                    $_POST['tahun'] ?? 0
                );

                $kuota1Petak = max(0, (int)($_POST['kuota_1petak'] ?? 0));
                $kuota2Petak = max(0, (int)($_POST['kuota_2petak'] ?? 0));
                $kuotaBerbakar = max(0, (int)($_POST['kuota_berbakar'] ?? 0));

                if (isset($_POST['jumlah_petak']) && trim((string)$_POST['jumlah_petak']) !== '' && !isset($_POST['kuota_1petak'])) {
                    $jumlahPetak = max(0, (int)$_POST['jumlah_petak']);
                    $kuota1Petak = $jumlahPetak;
                } else {
                    $jumlahPetak = $kuota1Petak + ($kuota2Petak * 2) + $kuotaBerbakar;
                }

                if (
                    $lokasiID <= 0 ||
                    $tahun < 2000 ||
                    $tahun > 2155 ||
                    $jumlahPetak < 0
                ) {
                    throw new Exception(
                        'Maklumat tahun atau kuota petak tidak sah.'
                    );
                }

                $conn->begin_transaction();

                try {

                    /* Semak lokasi */

                    $stmt = $conn->prepare(
                        "SELECT id
                         FROM lokasi_bazar
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param('i', $lokasiID);
                    $stmt->execute();

                    $lokasiWujud = $stmt->get_result()
                        ->num_rows > 0;

                    $stmt->close();

                    if (!$lokasiWujud) {
                        throw new Exception(
                            'Lokasi tidak ditemui.'
                        );
                    }

                    /* Kira permohonan yang telah diluluskan */

                    $stmt = $conn->prepare(
                        "SELECT COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah
                         FROM permohonan_bazar
                         WHERE lokasi_id = ?
                           AND tahun_bazar = ?
                           AND status = 'Diluluskan'"
                    );

                    $stmt->bind_param(
                        'ii',
                        $lokasiID,
                        $tahun
                    );

                    $stmt->execute();

                    $approvedCount = (int) $stmt
                        ->get_result()
                        ->fetch_assoc()['jumlah'];

                    $stmt->close();

                    if ($jumlahPetak < $approvedCount) {
                        throw new Exception(
                            'Jumlah petak (' . $jumlahPetak . ') tidak boleh kurang daripada ' .
                                $approvedCount .
                                ' petak permohonan yang telah diluluskan.'
                        );
                    }

                    /* Simpan atau kemaskini kuota tahunan & kategori */
                    $stmt = $conn->prepare(
                        "INSERT INTO petak_tahunan
                            (lokasi_id, tahun, jumlah_petak, kuota_1petak, kuota_2petak, kuota_berbakar)
                         VALUES (?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                            jumlah_petak = VALUES(jumlah_petak),
                            kuota_1petak = VALUES(kuota_1petak),
                            kuota_2petak = VALUES(kuota_2petak),
                            kuota_berbakar = VALUES(kuota_berbakar)"
                    );

                    $stmt->bind_param(
                        'iiiiii',
                        $lokasiID,
                        $tahun,
                        $jumlahPetak,
                        $kuota1Petak,
                        $kuota2Petak,
                        $kuotaBerbakar
                    );

                    $stmt->execute();
                    $stmt->close();

                    /* Kemaskini bil_petak_mpm dalam lokasi_bazar */
                    $stmt = $conn->prepare(
                        "UPDATE lokasi_bazar
                         SET bil_petak_mpm = ?
                         WHERE id = ?"
                    );

                    $stmt->bind_param(
                        'ii',
                        $jumlahPetak,
                        $lokasiID
                    );

                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();

                    $successMessage =
                        'Had kuota petak tahun ' . $tahun . ' (1 Petak: ' . $kuota1Petak . ', 2 Petak: ' . $kuota2Petak . ', Berbakar: ' . $kuotaBerbakar . ', Jumlah: ' . $jumlahPetak . ') berjaya disimpan.';

                    $selectedYear = $tahun;
                } catch (Throwable $e) {

                    $conn->rollback();
                    throw $e;
                }
            }

            /* =============================================
               5. SALIN KUOTA TAHUN SEBELUMNYA
            ============================================= */ elseif ($action === 'salin_tahun') {

                $tahunSasaran = (int) (
                    $_POST['tahun_sasaran'] ?? 0
                );

                $tahunSumber = $tahunSasaran - 1;

                if (
                    $tahunSasaran < 2001 ||
                    $tahunSasaran > 2155
                ) {
                    throw new Exception(
                        'Tahun sasaran tidak sah.'
                    );
                }

                $conn->begin_transaction();

                try {

                    /* Pastikan tahun sumber mempunyai data */

                    $stmt = $conn->prepare(
                        "SELECT COUNT(*) AS jumlah
                         FROM petak_tahunan
                         WHERE tahun = ?"
                    );

                    $stmt->bind_param('i', $tahunSumber);
                    $stmt->execute();

                    $sourceCount = (int) $stmt
                        ->get_result()
                        ->fetch_assoc()['jumlah'];

                    $stmt->close();

                    if ($sourceCount === 0) {
                        throw new Exception(
                            'Tiada kuota untuk tahun ' .
                                $tahunSumber .
                                '. Sila tetapkan kuota tahun tersebut dahulu.'
                        );
                    }

                    /*
                     * Salin lokasi yang masih wujud.
                     * Rekod sasaran yang sedia ada tidak ditindih.
                     */

                    $stmt = $conn->prepare(
                        "INSERT IGNORE INTO petak_tahunan
                            (lokasi_id, tahun, jumlah_petak, kuota_1petak, kuota_2petak, kuota_berbakar)
                         SELECT
                            p.lokasi_id,
                            ?,
                            p.jumlah_petak,
                            p.kuota_1petak,
                            p.kuota_2petak,
                            p.kuota_berbakar
                         FROM petak_tahunan p
                         INNER JOIN lokasi_bazar l
                            ON l.id = p.lokasi_id
                         WHERE p.tahun = ?"
                    );

                    $stmt->bind_param(
                        'ii',
                        $tahunSasaran,
                        $tahunSumber
                    );

                    $stmt->execute();

                    $copiedCount = $stmt->affected_rows;

                    $stmt->close();

                    $conn->commit();

                    $selectedYear = $tahunSasaran;

                    $successMessage =
                        'Penyalinan selesai. ' .
                        $copiedCount .
                        ' rekod petak baharu disalin daripada tahun ' .
                        $tahunSumber .
                        '. Rekod yang sedia ada tidak ditindih.';
                } catch (Throwable $e) {

                    $conn->rollback();
                    throw $e;
                }
            }

            /* =============================================
               6. TETAPAN TARIKH PERMOHONAN PETAK (TAHUNAN)
            ============================================= */ elseif ($action === 'simpan_tarikh_permohonan') {

                $tahunPermohonan = (int) (
                    $_POST['tahun'] ?? $selectedYear
                );

                $tarikhMula  = trim($_POST['tarikh_mula'] ?? '');
                $masaMula    = trim($_POST['masa_mula'] ?? '08:00');
                $tarikhTutup = trim($_POST['tarikh_tutup'] ?? '');
                $masaTutup   = trim($_POST['masa_tutup'] ?? '23:59');
                $catatan     = trim($_POST['catatan'] ?? '');

                if ($tahunPermohonan < 2000 || $tahunPermohonan > 2155) {
                    throw new Exception('Tahun yang dipilih tidak sah.');
                }

                if ($tarikhMula === '' || $tarikhTutup === '') {
                    throw new Exception('Sila tetapkan tarikh mula dan tarikh tutup permohonan.');
                }

                // Format masa
                if (strlen($masaMula) === 5) $masaMula .= ':00';
                if (strlen($masaTutup) === 5) $masaTutup .= ':59';

                $tzMY = new DateTimeZone('Asia/Kuala_Lumpur');
                $dtMulaCheck = DateTime::createFromFormat('Y-m-d H:i:s', $tarikhMula . ' ' . $masaMula, $tzMY);
                $dtTutupCheck = DateTime::createFromFormat('Y-m-d H:i:s', $tarikhTutup . ' ' . $masaTutup, $tzMY);

                if (!$dtMulaCheck || !$dtTutupCheck) {
                    throw new Exception('Format tarikh atau masa tidak sah.');
                }

                if ($dtTutupCheck <= $dtMulaCheck) {
                    throw new Exception('Tarikh & masa tutup mestilah selepas tarikh & masa mula permohonan.');
                }

                // Tentukan status: jika tidak dihantar dalam form, kekalkan status sedia ada atau lalai 'Aktif'
                if (isset($_POST['status'])) {
                    $statusTarikh = ($_POST['status'] === 'Tidak Aktif') ? 'Tidak Aktif' : 'Aktif';
                } else {
                    $chkCur = $conn->prepare("SELECT status FROM tetapan_permohonan WHERE tahun = ? ORDER BY id DESC LIMIT 1");
                    $chkCur->bind_param("i", $tahunPermohonan);
                    $chkCur->execute();
                    $resCur = $chkCur->get_result();
                    $statusTarikh = ($resCur && $resCur->num_rows > 0) ? $resCur->fetch_assoc()['status'] : 'Aktif';
                    $chkCur->close();
                }

                // Simpan atau kemaskini rekod dalam tetapan_permohonan (elak rekod berganda jika UNIQUE KEY tiada)
                $chkExist = $conn->prepare("SELECT id FROM tetapan_permohonan WHERE tahun = ? ORDER BY id DESC LIMIT 1");
                $chkExist->bind_param('i', $tahunPermohonan);
                $chkExist->execute();
                $resExist = $chkExist->get_result();
                $hasExistingRow = ($resExist && $resExist->num_rows > 0);
                $chkExist->close();

                if ($hasExistingRow) {
                    $stmtTarikh = $conn->prepare("
                        UPDATE tetapan_permohonan
                        SET tarikh_mula = ?,
                            masa_mula = ?,
                            tarikh_tutup = ?,
                            masa_tutup = ?,
                            status = ?,
                            catatan = ?
                        WHERE tahun = ?
                    ");
                    $stmtTarikh->bind_param(
                        'ssssssi',
                        $tarikhMula,
                        $masaMula,
                        $tarikhTutup,
                        $masaTutup,
                        $statusTarikh,
                        $catatan,
                        $tahunPermohonan
                    );
                } else {
                    $stmtTarikh = $conn->prepare("
                        INSERT INTO tetapan_permohonan
                            (tahun, tarikh_mula, masa_mula, tarikh_tutup, masa_tutup, status, catatan)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmtTarikh->bind_param(
                        'issssss',
                        $tahunPermohonan,
                        $tarikhMula,
                        $masaMula,
                        $tarikhTutup,
                        $masaTutup,
                        $statusTarikh,
                        $catatan
                    );
                }

                $stmtTarikh->execute();
                $stmtTarikh->close();

                // Selaraskan ke maklumat untuk keserasian peniaga
                $chkMak = $conn->prepare("SELECT id FROM maklumat WHERE tajuk LIKE ? OR YEAR(tarikh_mula) = ? ORDER BY id DESC LIMIT 1");
                $likeT = "%" . $tahunPermohonan . "%";
                $chkMak->bind_param("si", $likeT, $tahunPermohonan);
                $chkMak->execute();
                $resMak = $chkMak->get_result();
                if ($resMak->num_rows > 0) {
                    $rowM = $resMak->fetch_assoc();
                    $upMak = $conn->prepare("UPDATE maklumat SET tarikh_mula = ?, masa_mula = ?, tarikh_tutup = ?, masa_tutup = ?, status = ? WHERE id = ?");
                    $upMak->bind_param("sssssi", $tarikhMula, $masaMula, $tarikhTutup, $masaTutup, $statusTarikh, $rowM['id']);
                    $upMak->execute();
                    $upMak->close();
                }
                $chkMak->close();

                $selectedYear = $tahunPermohonan;
                $successMessage = 'Tarikh buka dan tutup permohonan petak tahun ' . $tahunPermohonan . ' berjaya disimpan.';
            }

            /* =============================================
               7. TUKAR STATUS PERMOHONAN (JADUAL TINDAKAN)
            ============================================= */ elseif ($action === 'tukar_status_tarikh') {

                $tahunTukar = (int)($_POST['tahun'] ?? 0);
                $statusBaru = ($_POST['status'] ?? '') === 'Aktif' ? 'Aktif' : 'Tidak Aktif';

                if ($tahunTukar < 2000 || $tahunTukar > 2155) {
                    throw new Exception('Tahun yang dipilih tidak sah.');
                }

                $stmtSt = $conn->prepare("UPDATE tetapan_permohonan SET status = ? WHERE tahun = ?");
                $stmtSt->bind_param("si", $statusBaru, $tahunTukar);
                $stmtSt->execute();
                $stmtSt->close();

                // Selaraskan juga ke maklumat untuk keserasian paparan portal/peniaga
                $chkMak = $conn->prepare("SELECT id FROM maklumat WHERE tajuk LIKE ? OR YEAR(tarikh_mula) = ? ORDER BY id DESC LIMIT 1");
                $likeT = "%" . $tahunTukar . "%";
                $chkMak->bind_param("si", $likeT, $tahunTukar);
                $chkMak->execute();
                $resMak = $chkMak->get_result();
                if ($resMak && $resMak->num_rows > 0) {
                    $rowM = $resMak->fetch_assoc();
                    $upMak = $conn->prepare("UPDATE maklumat SET status = ? WHERE id = ?");
                    $upMak->bind_param("si", $statusBaru, $rowM['id']);
                    $upMak->execute();
                    $upMak->close();
                }
                $chkMak->close();

                $selectedYear = $tahunTukar;
                $successMessage = 'Status permohonan bagi tahun ' . $tahunTukar . ' berjaya ditukar kepada ' . ($statusBaru === 'Aktif' ? 'Aktif (Dibuka)' : 'Tidak Aktif (Ditutup)') . '.';
            }

            /* =============================================
               8. PADAM TETAPAN TARIKH PERMOHONAN TAHUN
            ============================================= */ elseif ($action === 'padam_tarikh_permohonan') {

                $tahunPadam = (int)($_POST['tahun'] ?? 0);
                if ($tahunPadam > 0) {
                    $stmtDel = $conn->prepare("DELETE FROM tetapan_permohonan WHERE tahun = ?");
                    $stmtDel->bind_param("i", $tahunPadam);
                    $stmtDel->execute();
                    $stmtDel->close();
                    $successMessage = 'Rekod tarikh permohonan bagi tahun ' . $tahunPadam . ' berjaya dipadam.';
                }
            } else {
                throw new Exception(
                    'Tindakan yang diminta tidak sah.'
                );
            }
        } catch (mysqli_sql_exception $e) {
            $errorMessage = safeErrorMessage('Ralat pangkalan data semasa memproses permintaan.', $e->getMessage());
        } catch (Error $e) {
            $errorMessage = safeErrorMessage('Ralat sistem semasa memproses permintaan.', $e->getMessage());
        } catch (Throwable $e) {
            $errorMessage = $e->getMessage();
        }
    }
}

/* =========================================================
   AMBIL SENARAI LOKASI & KUOTA
========================================================= */

$lokasiList = [];

$stmt = $conn->prepare(
    "SELECT
        l.id,
        l.nama_lokasi,
        l.aktif,
        p.jumlah_petak,
        COALESCE(p.kuota_1petak, 0) AS kuota_1petak,
        COALESCE(p.kuota_2petak, 0) AS kuota_2petak,
        COALESCE(p.kuota_berbakar, 0) AS kuota_berbakar,
        COALESCE(a.jumlah_diluluskan, 0) AS jumlah_diluluskan
     FROM lokasi_bazar l

     LEFT JOIN petak_tahunan p
        ON p.lokasi_id = l.id
       AND p.tahun = ?

     LEFT JOIN (
        SELECT
            lokasi_id,
            COALESCE(SUM(CASE WHEN pilihan_petak LIKE '%2%' THEN 2 ELSE 1 END), 0) AS jumlah_diluluskan
        FROM permohonan_bazar
        WHERE tahun_bazar = ?
          AND status = 'Diluluskan'
        GROUP BY lokasi_id
     ) a
        ON a.lokasi_id = l.id

     ORDER BY l.nama_lokasi ASC"
);

$stmt->bind_param(
    'ii',
    $selectedYear,
    $selectedYear
);

$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $lokasiList[] = $row;
}

$stmt->close();

/* =========================================================
   TAHUN YANG BOLEH DIPILIH
========================================================= */

$tahunList = [];

for (
    $year = max(2026, $currentYear - 2);
    $year <= max(2035, $currentYear + 5);
    $year++
) {
    $tahunList[] = $year;
}

/* =========================================================
   AMBIL SENARAI TETAPAN TARIKH PERMOHONAN TAHUNAN
========================================================= */

$tarikhList = [];
$resTarikh = $conn->query("SELECT * FROM tetapan_permohonan ORDER BY tahun DESC, id ASC");
if ($resTarikh) {
    while ($t = $resTarikh->fetch_assoc()) {
        $tarikhList[$t['tahun']] = $t;
    }
}

$tarikhSelected = $tarikhList[$selectedYear] ?? null;
?>

<style>
    /* =========================================================
   PENGURUS PETAK
========================================================= */

    .petak-page {
        color: #243746;
    }

    .petak-page .petak-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        margin-bottom: 25px;
    }

    .petak-page .petak-heading h2 {
        margin: 0;
        font-size: 28px;
        font-weight: 800;
        color: #164e47;
    }

    .petak-page .petak-heading p {
        margin: 7px 0 0;
        color: #6b7d79;
    }

    .petak-page .petak-card {
        background: #fff;
        border: 1px solid #e7edf0;
        border-radius: 13px;
        padding: 22px;
        margin-bottom: 22px;
        box-shadow: 0 3px 12px rgba(25, 45, 60, .035);
    }

    .petak-page .petak-card-title {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 17px;
        font-weight: 700;
        margin-bottom: 18px;
    }

    .petak-page .petak-card-title i {
        color: #16866a;
        font-size: 20px;
    }

    .petak-page .form-label {
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 7px;
    }

    .petak-page .form-control,
    .petak-page .form-select {
        min-height: 42px;
        border-color: #dce5e9;
        border-radius: 8px;
        font-size: 14px;
    }

    .petak-page .form-control:focus,
    .petak-page .form-select:focus {
        border-color: #16866a;
        box-shadow: 0 0 0 3px rgba(22, 134, 106, .10);
    }

    .petak-page .btn-petak {
        background: #16866a;
        color: #fff;
        border: 1px solid #16866a;
        border-radius: 8px;
        padding: 9px 15px;
        font-size: 13px;
        font-weight: 600;
    }

    .petak-page .btn-petak:hover {
        background: #116d55;
        color: #fff;
    }

    .petak-page .btn-outline-petak {
        background: #fff;
        color: #16866a;
        border: 1px solid #16866a;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 13px;
        font-weight: 600;
    }

    .petak-page .btn-outline-petak:hover {
        background: #eaf7f2;
    }

    .petak-page .btn-outline-danger-petak {
        background: #fff;
        color: #dc2626;
        border: 1px solid #dc2626;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 13px;
        font-weight: 600;
        transition: all 0.2s ease;
    }

    .petak-page .btn-outline-danger-petak:hover {
        background: #fef2f2;
        color: #b91c1c;
        border-color: #b91c1c;
    }

    /* 滚动表格容器 */
    .petak-table-wrap {
        width: 100%;
        overflow-x: auto;
        overflow-y: auto;
        max-height: 600px;
        -webkit-overflow-scrolling: touch;
        border-radius: 8px;
    }

    /* 保持表格宽度，空间不足时显示横向滚动条 */
    .petak-table {
        width: 100%;
        min-width: 1100px;
        border-collapse: separate;
        border-spacing: 0;
    }

    /* 表头固定，向下滚动时仍然看得到 */
    .petak-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f1f5f9;
    }

    /* 滚动条样式 */
    .petak-table-wrap::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }

    .petak-table-wrap::-webkit-scrollbar-track {
        background: #f1f5f9;
        border-radius: 10px;
    }

    .petak-table-wrap::-webkit-scrollbar-thumb {
        background: #94a3b8;
        border-radius: 10px;
    }

    .petak-table-wrap::-webkit-scrollbar-thumb:hover {
        background: #64748b;
    }

    .petak-page .petak-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 850px;
    }

    .petak-page .petak-table th {
        background: #f5f8f8;
        color: #536571;
        font-size: 12px;
        font-weight: 700;
        padding: 14px 12px;
        text-align: left;
        white-space: nowrap;
        border-bottom: 1px solid #e4ebee;
    }

    .petak-page .petak-table td {
        padding: 15px 12px;
        font-size: 13px;
        border-bottom: 1px solid #edf1f3;
        vertical-align: middle;
    }

    .petak-page .petak-table tbody tr:hover {
        background: #fbfdfc;
    }

    .petak-page .petak-number {
        font-weight: 700;
        font-size: 15px;
    }

    .petak-page .petak-muted {
        color: #85939d;
    }

    .petak-page .petak-badge {
        display: inline-block;
        padding: 5px 9px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .petak-page .petak-badge.active {
        background: #e6f7ee;
        color: #18794e;
    }

    .petak-page .petak-badge.inactive {
        background: #f1f3f5;
        color: #687580;
    }

    .petak-page .petak-badge.warning {
        background: #fff3d9;
        color: #966000;
    }

    .petak-page .petak-badge.danger {
        background: #fdeaea;
        color: #b42318;
    }

    .petak-page .petak-inline-form {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .petak-page .petak-inline-form .form-control {
        width: 105px;
    }

    .petak-page .petak-location-form {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }

    .petak-page .petak-location-form .form-control {
        min-width: 190px;
    }

    .petak-page .petak-actions {
        display: flex;
        gap: 7px;
        flex-wrap: wrap;
    }

    .petak-page .petak-small-btn {
        padding: 6px 9px;
        font-size: 12px;
    }

    .petak-page .petak-help {
        color: #75848e;
        font-size: 12px;
        line-height: 1.6;
        margin-top: 10px;
    }

    .petak-page .petak-empty {
        text-align: center;
        color: #84929b;
        padding: 30px 15px;
    }

    @media (max-width: 768px) {
        .petak-page .petak-card {
            padding: 16px;
        }

        .petak-page .petak-heading h2 {
            font-size: 22px;
        }
    }
</style>

<div class="petak-page">

    <!-- PAGE HEADER -->

    <div class="petak-heading">
        <div>
            <h2>
                Pengurusan Petak
            </h2>

            <p>
                Pengurusan lokasi bazar dan kuota petak mengikut tahun.
            </p>
        </div>
    </div>

    <!-- SUCCESS MESSAGE -->

    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i>
            <?= petak_h($successMessage) ?>

            <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ERROR MESSAGE -->

    <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle-fill me-2"></i>
            <?= petak_h($errorMessage) ?>

            <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>


    <!-- =====================================================
         A. TETAPAN TARIKH PERMOHONAN PETAK (TAHUNAN)
    ====================================================== -->

    <div class="petak-card" id="bahagianTarikhPermohonan" style="border-left: 4px solid #16866a;">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="petak-card-title mb-0">
                <i class="bi bi-calendar-range"></i>
                Tetapan Tarikh Permohonan Petak &amp; Tarikh Tutup (Tahunan)
            </div>

            <?php
            $tzMY = new DateTimeZone('Asia/Kuala_Lumpur');
            $nowDtObj = new DateTime('now', $tzMY);
            $currentStatusBadge = '';
            if ($tarikhSelected) {
                $tStartObj = new DateTime($tarikhSelected['tarikh_mula'] . ' ' . $tarikhSelected['masa_mula'], $tzMY);
                $tEndObj   = new DateTime($tarikhSelected['tarikh_tutup'] . ' ' . $tarikhSelected['masa_tutup'], $tzMY);

                if ($tarikhSelected['status'] !== 'Aktif') {
                    $currentStatusBadge = '<span class="petak-badge danger"><i class="bi bi-x-circle me-1"></i> Tidak Aktif / Ditutup</span>';
                } elseif ($nowDtObj < $tStartObj) {
                    $currentStatusBadge = '<span class="petak-badge warning"><i class="bi bi-clock me-1"></i> Belum Dibuka (Mula: ' . $tStartObj->format('d/m/Y h:i A') . ')</span>';
                } elseif ($nowDtObj >= $tStartObj && $nowDtObj <= $tEndObj) {
                    $currentStatusBadge = '<span class="petak-badge active"><i class="bi bi-check-circle me-1"></i> Permohonan Sedang Dibuka</span>';
                } else {
                    $currentStatusBadge = '<span class="petak-badge danger"><i class="bi bi-lock me-1"></i> Permohonan Telah Ditutup</span>';
                }
            } else {
                $currentStatusBadge = '<span class="petak-badge inactive"><i class="bi bi-question-circle me-1"></i> Belum Ditetapkan bagi Tahun ' . petak_h($selectedYear) . '</span>';
            }
            ?>

            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="badge bg-light text-secondary border fw-normal" style="font-size: 12px;">
                    <i class="bi bi-clock me-1"></i> Waktu Sistem: <?= $nowDtObj->format('d/m/Y h:i A') ?>
                </span>
                <?= $currentStatusBadge ?>
            </div>
        </div>

        <p class="petak-help mt-0 mb-3" style="color: #556965;">
            Tetapkan tarikh mula dan tarikh tutup bagi permohonan petak bazar untuk setiap tahun. Tarikh ini boleh diubah dan dikemaskini pada bila-bila masa mengikut takwim pihak Majlis.
        </p>

        <!-- Form Tetapkan / Ubah Tarikh -->
        <form method="POST" id="formTarikhPermohonan" class="p-3 mb-4 rounded-3" style="background: #f8faf9; border: 1px solid #e1e9e7;">

            <input type="hidden"
                name="csrf_token"
                value="<?= petak_h($_SESSION['petak_csrf']) ?>">

            <input type="hidden"
                name="action"
                value="simpan_tarikh_permohonan">

            <div class="row g-3 align-items-end">

                <div class="col-md-2 col-sm-6">
                    <label class="form-label">Tahun Permohonan</label>
                    <select name="tahun" id="input_tahun_permohonan" class="form-select" required>
                        <?php foreach ($tahunList as $y): ?>
                            <option value="<?= $y ?>" <?= $selectedYear === $y ? 'selected' : '' ?>>
                                <?= $y ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3 col-sm-6">
                    <label class="form-label">Tarikh Buka <span class="text-danger">*</span></label>
                    <input type="date"
                        name="tarikh_mula"
                        id="input_tarikh_mula"
                        class="form-control"
                        value="<?= petak_h($tarikhSelected['tarikh_mula'] ?? date('Y-01-01')) ?>"
                        required>
                </div>

                <div class="col-md-2 col-sm-6">
                    <label class="form-label">Masa Buka</label>
                    <input type="time"
                        name="masa_mula"
                        id="input_masa_mula"
                        class="form-control"
                        value="<?= petak_h(substr($tarikhSelected['masa_mula'] ?? '08:00', 0, 5)) ?>"
                        required>
                </div>

                <div class="col-md-3 col-sm-6">
                    <label class="form-label">Tarikh Tutup <span class="text-danger">*</span></label>
                    <input type="date"
                        name="tarikh_tutup"
                        id="input_tarikh_tutup"
                        class="form-control"
                        value="<?= petak_h($tarikhSelected['tarikh_tutup'] ?? date('Y-12-31')) ?>"
                        required>
                </div>

                <div class="col-md-2 col-sm-6">
                    <label class="form-label">Masa Tutup</label>
                    <input type="time"
                        name="masa_tutup"
                        id="input_masa_tutup"
                        class="form-control"
                        value="<?= petak_h(substr($tarikhSelected['masa_tutup'] ?? '17:00', 0, 5)) ?>"
                        required>
                </div>

                <div class="col-md-9 col-sm-12">
                    <label class="form-label">Catatan / Tajuk Makluman (Pilihan)</label>
                    <input type="text"
                        name="catatan"
                        id="input_catatan_tarikh"
                        class="form-control"
                        placeholder="Contoh: Permohonan Bazar Ramadan <?= petak_h($selectedYear) ?>"
                        value="<?= petak_h($tarikhSelected['catatan'] ?? ('Permohonan Bazar Ramadan ' . $selectedYear)) ?>">
                </div>

                <div class="col-md-3 col-sm-12">
                    <button type="submit" class="btn btn-petak w-100">
                        <i class="bi bi-calendar-check me-1"></i>
                        Simpan / Ubah Tarikh
                    </button>
                </div>

            </div>

        </form>

        <!-- Senarai Rekod Tarikh Tahunan -->
        <div class="mt-2">
            <div class="fw-bold mb-2 text-secondary" style="font-size: 13px;">
                <i class="bi bi-clock-history me-1"></i> Rekod Tarikh Permohonan Mengikut Tahun:
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover align-middle mb-0" style="font-size: 13px;">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 70px;">Tahun</th>
                            <th>Tarikh &amp; Masa Buka</th>
                            <th>Tarikh &amp; Masa Tutup</th>
                            <th>Status Sistem</th>
                            <th>Catatan</th>
                            <th style="width: 250px; text-align: center;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tarikhList)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-3 text-muted">Tiada tetapan tarikh direkodkan.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($tarikhList as $tRow): ?>
                                <?php
                                $rStartObj = new DateTime($tRow['tarikh_mula'] . ' ' . $tRow['masa_mula'], $tzMY);
                                $rEndObj   = new DateTime($tRow['tarikh_tutup'] . ' ' . $tRow['masa_tutup'], $tzMY);
                                $rBadge = '';
                                if ($tRow['status'] !== 'Aktif') {
                                    $rBadge = '<span class="badge bg-danger">Ditutup</span>';
                                } elseif ($nowDtObj >= $rStartObj && $nowDtObj <= $rEndObj) {
                                    $rBadge = '<span class="badge bg-success">Dibuka</span>';
                                } elseif ($nowDtObj < $rStartObj) {
                                    $rBadge = '<span class="badge bg-warning text-dark">Belum Buka</span>';
                                } else {
                                    $rBadge = '<span class="badge bg-secondary">Tamat</span>';
                                }
                                ?>
                                <tr class="<?= $selectedYear === (int)$tRow['tahun'] ? 'table-warning' : '' ?>">
                                    <td><strong><?= petak_h($tRow['tahun']) ?></strong></td>
                                    <td>
                                        <i class="bi bi-calendar-check text-success me-1"></i>
                                        <?= $rStartObj->format('d/m/Y') ?> <small class="text-muted"><?= $rStartObj->format('h:i A') ?></small>
                                    </td>
                                    <td>
                                        <i class="bi bi-calendar-x text-danger me-1"></i>
                                        <?= $rEndObj->format('d/m/Y') ?> <small class="text-muted"><?= $rEndObj->format('h:i A') ?></small>
                                    </td>
                                    <td><?= $rBadge ?></td>
                                    <td><?= petak_h($tRow['catatan'] ?: '-') ?></td>
                                    <td class="text-center" style="white-space: nowrap;">
                                        <!-- Tindakan Status Permohonan (Buka / Tutup) -->
                                        <form method="POST" style="display:inline-block;" class="m-0 me-1"
                                            onsubmit="return confirm('Adakah anda pasti mahu menukar status permohonan tahun <?= petak_h($tRow['tahun']) ?> kepada <?= $tRow['status'] === 'Aktif' ? 'Tutup' : 'Buka' ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= petak_h($_SESSION['petak_csrf']) ?>">
                                            <input type="hidden" name="action" value="tukar_status_tarikh">
                                            <input type="hidden" name="tahun" value="<?= petak_h($tRow['tahun']) ?>">
                                            <?php if ($tRow['status'] === 'Aktif'): ?>
                                                <input type="hidden" name="status" value="Tidak Aktif">
                                                <button type="submit" class="btn btn-sm btn-success py-0 px-2 fw-semibold text-white" style="font-size: 11.5px; height: 26px; line-height: 24px;" title="Status semasa: Buka. Klik untuk tukar kepada Tutup.">
                                                    <i class="bi bi-check-circle me-1"></i> Buka
                                                </button>
                                            <?php else: ?>
                                                <input type="hidden" name="status" value="Aktif">
                                                <button type="submit" class="btn btn-sm btn-danger py-0 px-2 fw-semibold text-white" style="font-size: 11.5px; height: 26px; line-height: 24px;" title="Status semasa: Tutup. Klik untuk tukar kepada Buka.">
                                                    <i class="bi bi-x-circle me-1"></i> Tutup
                                                </button>
                                            <?php endif; ?>
                                        </form>

                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary py-0 px-2 me-1 btn-ubah-tarikh"
                                            style="font-size: 11.5px; height: 26px; line-height: 24px;"
                                            data-tahun="<?= petak_h($tRow['tahun'] ?? '') ?>"
                                            data-tarikh-mula="<?= petak_h($tRow['tarikh_mula'] ?? '') ?>"
                                            data-masa-mula="<?= petak_h(substr((string)($tRow['masa_mula'] ?? '08:00'), 0, 5)) ?>"
                                            data-tarikh-tutup="<?= petak_h($tRow['tarikh_tutup'] ?? '') ?>"
                                            data-masa-tutup="<?= petak_h(substr((string)($tRow['masa_tutup'] ?? '17:00'), 0, 5)) ?>"
                                            data-status="<?= petak_h($tRow['status'] ?? 'Aktif') ?>"
                                            data-catatan="<?= petak_h($tRow['catatan'] ?? '') ?>"
                                            onclick="editTarikhFromBtn(this)">
                                            <i class="bi bi-pencil-square me-1"></i> Ubah Tarikh
                                        </button>

                                        <form method="POST" style="display:inline-block;" class="m-0"
                                            onsubmit="return confirm('Adakah anda pasti mahu memadam rekod tarikh permohonan bagi tahun <?= petak_h($tRow['tahun']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= petak_h($_SESSION['petak_csrf']) ?>">
                                            <input type="hidden" name="action" value="padam_tarikh_permohonan">
                                            <input type="hidden" name="tahun" value="<?= petak_h($tRow['tahun']) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size: 11.5px; height: 26px; line-height: 24px;" title="Padam Rekod Tahun <?= petak_h($tRow['tahun']) ?>">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Modal Ubah Tarikh Permohonan -->
    <div class="modal fade" id="modalUbahTarikh" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= petak_h($_SESSION['petak_csrf']) ?>">
                    <input type="hidden" name="action" value="simpan_tarikh_permohonan">
                    <div class="modal-header" style="background: #16866a; color: #fff;">
                        <h5 class="modal-title fw-bold" style="font-size: 1rem;">
                            <i class="bi bi-calendar-event me-2"></i>Ubah Tarikh Permohonan Tahun <span id="modal_ubah_tahun_label"></span>
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="tahun" id="modal_ubah_tahun">
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold">Tarikh Buka <span class="text-danger">*</span></label>
                                <input type="date" name="tarikh_mula" id="modal_ubah_tarikh_mula" class="form-control" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold">Masa Buka <span class="text-danger">*</span></label>
                                <input type="time" name="masa_mula" id="modal_ubah_masa_mula" class="form-control" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold text-danger">Tarikh Tutup <span class="text-danger">*</span></label>
                                <input type="date" name="tarikh_tutup" id="modal_ubah_tarikh_tutup" class="form-control" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold text-danger">Masa Tutup <span class="text-danger">*</span></label>
                                <input type="time" name="masa_tutup" id="modal_ubah_masa_tutup" class="form-control" required>
                                <div class="form-text" style="font-size: 11.5px;">Contoh: 11:59 PM = 23:59</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Status Permohonan</label>
                                <select name="status" id="modal_ubah_status" class="form-select">
                                    <option value="Aktif">Aktif (Buka mengikut tarikh &amp; masa)</option>
                                    <option value="Tidak Aktif">Tidak Aktif (Tutup secara manual)</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Catatan / Tajuk Makluman</label>
                                <input type="text" name="catatan" id="modal_ubah_catatan" class="form-control" placeholder="Contoh: Permohonan Bazar Ramadan 2026">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-petak">
                            <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    function editTarikhFromBtn(btn) {
        if (!btn) return;
        const tahun = btn.getAttribute('data-tahun') || '';
        const tarikhMula = btn.getAttribute('data-tarikh-mula') || '';
        const masaMula = (btn.getAttribute('data-masa-mula') || '08:00').substring(0, 5);
        const tarikhTutup = btn.getAttribute('data-tarikh-tutup') || '';
        const masaTutup = (btn.getAttribute('data-masa-tutup') || '17:00').substring(0, 5);
        const status = btn.getAttribute('data-status') || 'Aktif';
        const catatan = btn.getAttribute('data-catatan') || '';

        const modalEl = document.getElementById('modalUbahTarikh');
        if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            document.getElementById('modal_ubah_tahun_label').textContent = tahun;
            document.getElementById('modal_ubah_tahun').value = tahun;
            document.getElementById('modal_ubah_tarikh_mula').value = tarikhMula;
            document.getElementById('modal_ubah_masa_mula').value = masaMula;
            document.getElementById('modal_ubah_tarikh_tutup').value = tarikhTutup;
            document.getElementById('modal_ubah_masa_tutup').value = masaTutup;
            document.getElementById('modal_ubah_status').value = status;
            document.getElementById('modal_ubah_catatan').value = catatan;
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }

        // Fallback: isi borang utama di atas jadual jika Bootstrap Modal tiada
        const elTahun = document.getElementById('input_tahun_permohonan');
        if (elTahun) elTahun.value = tahun;
        const elTM = document.getElementById('input_tarikh_mula');
        if (elTM) elTM.value = tarikhMula;
        const elMM = document.getElementById('input_masa_mula');
        if (elMM) elMM.value = masaMula;
        const elTT = document.getElementById('input_tarikh_tutup');
        if (elTT) elTT.value = tarikhTutup;
        const elMT = document.getElementById('input_masa_tutup');
        if (elMT) elMT.value = masaTutup;
        const elCat = document.getElementById('input_catatan_tarikh');
        if (elCat) elCat.value = catatan;
        const formEl = document.getElementById('formTarikhPermohonan');
        if (formEl) {
            formEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            formEl.style.transition = 'box-shadow 0.3s ease';
            formEl.style.boxShadow = '0 0 0 3px rgba(22, 134, 106, 0.35)';
            setTimeout(() => { formEl.style.boxShadow = ''; }, 1800);
        }
    }
    </script>

    <!-- =====================================================
         B. TAMBAH LOKASI
    ====================================================== -->

    <div class="petak-card">

        <div class="petak-card-title">
            <i class="bi bi-geo-alt"></i>
            Tambah Lokasi Bazar
        </div>

        <form method="POST">

            <input type="hidden"
                name="csrf_token"
                value="<?= petak_h($_SESSION['petak_csrf']) ?>">

            <input type="hidden"
                name="action"
                value="tambah_lokasi">

            <div class="row align-items-end g-3">

                <div class="col-md-8">

                    <label class="form-label">
                        Nama Lokasi
                    </label>

                    <input type="text"
                        name="nama_lokasi"
                        class="form-control"
                        maxlength="255"
                        placeholder="Contoh: Taman Bahagia"
                        required>

                </div>

                <div class="col-md-4">

                    <button type="submit"
                        class="btn btn-petak w-100">

                        <i class="bi bi-plus-circle me-1"></i>
                        Tambah Lokasi

                    </button>

                </div>

            </div>

            <div class="petak-help">
                Lokasi baharu tidak menerima kuota secara automatik.
                Tetapkan jumlah petak bagi tahun yang berkaitan selepas lokasi ditambah.
            </div>

        </form>

    </div>

    <!-- =====================================================
         C. SENARAI LOKASI & KUOTA
    ====================================================== -->

    <?php
    $sumK1 = 0;
    $sumK2 = 0;
    $sumKb = 0;
    $sumPetakTahun = 0;
    foreach ($lokasiList as $lokRow) {
        $sumK1 += (int) ($lokRow['kuota_1petak'] ?? 0);
        $sumK2 += (int) ($lokRow['kuota_2petak'] ?? 0);
        $sumKb += (int) ($lokRow['kuota_berbakar'] ?? 0);
        if ($lokRow['jumlah_petak'] !== null) {
            $sumPetakTahun += (int) $lokRow['jumlah_petak'];
        }
    }
    $sumPeniagaTahun = $sumK1 + $sumK2 + $sumKb;
    ?>

    <div class="petak-card">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <div class="petak-card-title mb-0">
                    <i class="bi bi-table"></i>
                    Senarai Petak Tahun <?= petak_h($selectedYear) ?>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill fw-bold" style="font-size:0.84rem;">
                    <i class="bi bi-grid-3x3-gap-fill me-1"></i>
                    Jumlah Petak: <?= number_format($sumPetakTahun) ?>
                </span>
                <?php if ($sumPeniagaTahun > 0): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill fw-semibold" style="font-size:0.82rem;">
                        <i class="bi bi-people-fill me-1"></i>
                        Kuota Peniaga: <?= number_format($sumPeniagaTahun) ?>
                    </span>
                <?php endif; ?>
            </div>
            <form method="GET" action="dashboard.php" class="d-inline-flex align-items-center gap-2">
                <input type="hidden" name="page" value="petak">
                <label class="form-label mb-0 small text-muted">Tahun Bazar:</label>
                <select name="tahun" class="form-select form-select-sm" style="width: auto; font-weight: 600;" onchange="this.form.submit()">
                    <?php foreach ($tahunList as $year): ?>
                        <option value="<?= $year ?>" <?= $selectedYear === $year ? 'selected' : '' ?>><?= $year ?></option>
                    <?php endforeach; ?>
                    <?php if (!in_array($selectedYear, $tahunList, true)): ?>
                        <option value="<?= $selectedYear ?>" selected><?= $selectedYear ?></option>
                    <?php endif; ?>
                </select>
            </form>
        </div>

        <div class="petak-table-wrap">

            <table class="petak-table">

                <thead>
                    <tr>
                        <th style="width:45px;">Bil.</th>
                        <th>Nama Lokasi</th>
                        <th>Status</th>
                        <th style="text-align:center;">Had 1 Petak</th>
                        <th style="text-align:center;">Had 2 Petak</th>
                        <th style="text-align:center;">Had Berbakar (1 Petak)</th>
                        <th style="text-align:center;">Jumlah Petak</th>
                        <th style="text-align:center;">Tetapan Had Kuota</th>
                        <th style="text-align:center;">Tindakan</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($lokasiList)): ?>

                        <tr>
                            <td colspan="9" class="petak-empty">
                                Tiada lokasi dijumpai.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($lokasiList as $index => $lokasi): ?>

                            <?php
                            $jumlahPetak = $lokasi['jumlah_petak'] !== null
                                ? (int) $lokasi['jumlah_petak']
                                : null;
                            $k1 = (int) ($lokasi['kuota_1petak'] ?? 0);
                            $k2 = (int) ($lokasi['kuota_2petak'] ?? 0);
                            $kb = (int) ($lokasi['kuota_berbakar'] ?? 0);

                            $aktif = (int) $lokasi['aktif'] === 1;
                            ?>

                            <tr>

                                <td>
                                    <?= $index + 1 ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= petak_h($lokasi['nama_lokasi']) ?>
                                    </strong>
                                </td>

                                <td>

                                    <?php if ($aktif): ?>

                                        <span class="petak-badge active">
                                            Aktif
                                        </span>

                                    <?php else: ?>

                                        <span class="petak-badge inactive">
                                            Tidak Aktif
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td style="text-align:center;">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 fw-bold" style="font-size:0.85rem;">
                                        <?= $k1 ?>
                                    </span>
                                </td>

                                <td style="text-align:center;">
                                    <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1 fw-bold" style="font-size:0.85rem;">
                                        <?= $k2 ?>
                                    </span>
                                </td>

                                <td style="text-align:center;">
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 fw-bold" style="font-size:0.85rem;">
                                        <?= $kb ?>
                                    </span>
                                </td>

                                <td style="text-align:center;">

                                    <?php if ($jumlahPetak === null): ?>

                                        <span class="petak-badge warning">
                                            Belum ditetapkan
                                        </span>

                                    <?php else: ?>

                                        <span class="petak-number fw-bold text-success" style="font-size:1.05rem;">
                                            <?= number_format($jumlahPetak) ?>
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td style="text-align:center;">

                                    <button type="button"
                                        class="btn btn-sm btn-outline-primary fw-semibold px-2 py-1"
                                        style="font-size:0.82rem; border-radius:6px;"
                                        onclick="petakEditKuota(
                                            <?= (int) $lokasi['id'] ?>,
                                            <?= htmlspecialchars(json_encode($lokasi['nama_lokasi']), ENT_QUOTES, 'UTF-8') ?>,
                                            <?= $k1 ?>,
                                            <?= $k2 ?>,
                                            <?= $kb ?>,
                                            <?= (int)$jumlahPetak ?>
                                        )"
                                        title="Tetapkan Had Kuota Mengikut Kategori">
                                        <i class="bi bi-sliders me-1"></i> Tetapkan Had
                                    </button>

                                </td>

                                <td>

                                    <div class="petak-actions">

                                        <button type="button"
                                            class="btn btn-outline-petak petak-small-btn"
                                            onclick="petakEditLokasi(
                                                <?= (int) $lokasi['id'] ?>,
                                                <?= htmlspecialchars(
                                                    json_encode(
                                                        $lokasi['nama_lokasi'],
                                                        JSON_HEX_APOS |
                                                            JSON_HEX_QUOT |
                                                            JSON_HEX_TAG |
                                                            JSON_HEX_AMP
                                                    ),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            )">

                                            <i class="bi bi-pencil"></i>
                                            Edit

                                        </button>

                                        <form method="POST"
                                            onsubmit="return confirm('Adakah anda pasti mahu memadam lokasi <?= petak_h($lokasi['nama_lokasi']) ?>? Tindakan ini tidak boleh dibatalkan.');">

                                            <input type="hidden"
                                                name="csrf_token"
                                                value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                                            <input type="hidden"
                                                name="action"
                                                value="padam_lokasi">

                                            <input type="hidden"
                                                name="lokasi_id"
                                                value="<?= (int) $lokasi['id'] ?>">

                                            <button type="submit"
                                                class="btn btn-outline-danger-petak petak-small-btn"
                                                title="Padam Lokasi">
                                                <i class="bi bi-trash"></i> Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

                <?php if (!empty($lokasiList)): ?>
                    <tfoot>
                        <tr style="background:#f0fdfa; font-weight:700; border-top:2px solid #99f6e4;">
                            <td colspan="3" style="text-align:right; color:#115e59; padding:12px 14px;">
                                Jumlah Keseluruhan Tahun <?= petak_h($selectedYear) ?>:
                            </td>
                            <td style="text-align:center; color:#1d4ed8; padding:12px 8px;">
                                <?= number_format($sumK1) ?>
                            </td>
                            <td style="text-align:center; color:#0284c7; padding:12px 8px;">
                                <?= number_format($sumK2) ?>
                            </td>
                            <td style="text-align:center; color:#b45309; padding:12px 8px;">
                                <?= number_format($sumKb) ?>
                            </td>
                            <td style="text-align:center; color:#15803d; font-size:1.08rem; padding:12px 8px;">
                                <?= number_format($sumPetakTahun) ?>
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>

            </table>

        </div>
    </div>

</div>


<!-- =========================================================
     MODAL EDIT LOKASI
========================================================== -->

<div class="modal fade"
    id="petakEditModal"
    tabindex="-1"
    aria-labelledby="petakEditModalLabel"
    aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title"
                        id="petakEditModalLabel">

                        <i class="bi bi-pencil-square me-2"></i>
                        Kemaskini Lokasi

                    </h5>

                    <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                    <input type="hidden"
                        name="action"
                        value="kemaskini_lokasi">

                    <input type="hidden"
                        name="lokasi_id"
                        id="petakEditID">

                    <label class="form-label">
                        Nama Lokasi
                    </label>

                    <input type="text"
                        name="nama_lokasi"
                        id="petakEditNama"
                        class="form-control"
                        maxlength="255"
                        required>

                </div>

                <div class="modal-footer">

                    <button type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal">

                        Batal

                    </button>

                    <button type="submit"
                        class="btn btn-petak">

                        Simpan Perubahan

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script>
    function petakEditLokasi(id, nama) {

        document.getElementById('petakEditID').value = id;
        document.getElementById('petakEditNama').value = nama;

        const modalElement = document.getElementById('petakEditModal');

        if (typeof bootstrap === 'undefined') {
            alert('Bootstrap JavaScript belum dimuatkan.');
            return;
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);

        modal.show();
    }

    function petakEditKuota(id, nama, k1, k2, kb, jml) {
        document.getElementById('kuotaLokasiID').value = id;
        document.getElementById('kuotaLokasiNama').textContent = nama;
        document.getElementById('inputKuota1Petak').value = k1;
        document.getElementById('inputKuota2Petak').value = k2;
        document.getElementById('inputKuotaBerbakar').value = kb;
        calcTotalPetak();

        const modalElement = document.getElementById('petakModalKuota');
        if (typeof bootstrap === 'undefined') {
            alert('Bootstrap JavaScript belum dimuatkan.');
            return;
        }
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
        modal.show();
    }

    function calcTotalPetak() {
        const k1 = parseInt(document.getElementById('inputKuota1Petak').value) || 0;
        const k2 = parseInt(document.getElementById('inputKuota2Petak').value) || 0;
        const kb = parseInt(document.getElementById('inputKuotaBerbakar').value) || 0;
        const total = k1 + (k2 * 2) + kb;
        const prev = document.getElementById('previewTotalPetak');
        if (prev) {
            prev.textContent = total.toLocaleString();
        }
    }
</script>

<!-- =========================================================
     MODAL TETAPAN HAD KUOTA MENGIKUT KATEGORI
========================================================== -->

<div class="modal fade"
    id="petakModalKuota"
    tabindex="-1"
    aria-labelledby="petakModalKuotaLabel"
    aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title" id="petakModalKuotaLabel">
                        <i class="bi bi-sliders me-2 text-primary"></i>
                        Tetapan Had Kuota: <span id="kuotaLokasiNama" class="text-dark fw-bold"></span>
                    </h5>

                    <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                        name="csrf_token"
                        value="<?= petak_h($_SESSION['petak_csrf']) ?>">

                    <input type="hidden"
                        name="action"
                        value="simpan_petak">

                    <input type="hidden"
                        name="lokasi_id"
                        id="kuotaLokasiID">

                    <input type="hidden"
                        name="tahun"
                        value="<?= $selectedYear ?>">

                    <div class="alert alert-info py-2 px-3 small mb-3" style="font-size:0.83rem;">
                        <i class="bi bi-info-circle me-1"></i>
                        Tetapkan had permohonan bagi setiap kategori petak untuk tahun <strong><?= $selectedYear ?></strong>. Had ini menentukan senarai kelayakan automatik mengikut masa pendaftaran pemohon di portal Staf/Admin.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold d-flex justify-content-between mb-1" style="font-size:0.9rem;">
                            <span><i class="bi bi-shop text-primary me-1"></i> Had 1 Petak (Biasa)</span>
                            <span class="text-muted small">Unit: 1 Petak</span>
                        </label>
                        <input type="number"
                            name="kuota_1petak"
                            id="inputKuota1Petak"
                            class="form-control"
                            min="0"
                            step="1"
                            required
                            oninput="calcTotalPetak()">
                        <div class="form-text small" style="font-size:0.75rem;">Jumlah kuota permohonan 1 petak yang layak diluluskan.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold d-flex justify-content-between mb-1" style="font-size:0.9rem;">
                            <span><i class="bi bi-shop-window text-info me-1"></i> Had 2 Petak (Berkembar)</span>
                            <span class="text-muted small">Unit: 2 Petak</span>
                        </label>
                        <input type="number"
                            name="kuota_2petak"
                            id="inputKuota2Petak"
                            class="form-control"
                            min="0"
                            step="1"
                            required
                            oninput="calcTotalPetak()">
                        <div class="form-text small" style="font-size:0.75rem;">Jumlah permohonan 2 petak (1 permohonan menggunakan 2 petak fizikal).</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold d-flex justify-content-between mb-1" style="font-size:0.9rem;">
                            <span><i class="bi bi-fire text-warning me-1"></i> Had Petak Berbakar (1 Petak)</span>
                            <span class="text-muted small">Unit: 1 Petak Berbakar</span>
                        </label>
                        <input type="number"
                            name="kuota_berbakar"
                            id="inputKuotaBerbakar"
                            class="form-control"
                            min="0"
                            step="1"
                            required
                            oninput="calcTotalPetak()">
                        <div class="form-text small" style="font-size:0.75rem;">Khas bagi jualan makanan berunsur pembakaran/asap.</div>
                    </div>

                    <div class="p-3 bg-light rounded-3 border d-flex align-items-center justify-content-between mt-3">
                        <span class="fw-bold text-dark" style="font-size:0.88rem;">Anggaran Jumlah Petak Fizikal Lokasi:</span>
                        <span id="previewTotalPetak" class="fw-bold text-success fs-5">0</span>
                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal">
                        Batal
                    </button>

                    <button type="submit"
                        class="btn btn-petak">
                        <i class="bi bi-check2-circle me-1"></i> Simpan Had Kuota
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>