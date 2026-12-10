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

$gmail = $_SESSION['user_emel'] ?? '';
$username = $_SESSION['peniaga_nama'] ?? ($_SESSION['user_nama'] ?? '');
$peniagaId = (int)($_SESSION['peniaga_id'] ?? 0);

// Dapatkan maklumat akaun peniaga untuk auto-isi borang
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

// Maklumat profil peniaga yang dikunci
$profileNama = trim($peniagaData['nama'] ?? ($_SESSION['peniaga_nama'] ?? ($_SESSION['user_nama'] ?? '')));
$rawProfileNoKp = trim($peniagaData['no_kp'] ?? ($_SESSION['peniaga_no_kp'] ?? ($_SESSION['user_no_kp'] ?? '')));
$profileCleanNoKp = preg_replace('/\D/', '', $rawProfileNoKp);
$profileNoKp = formatNoKp($rawProfileNoKp);
$isIcJohor = isJohorIc($profileNoKp);
$profileNoTel = trim($peniagaData['no_tel'] ?? ($_SESSION['peniaga_tel'] ?? ''));
$profileAlamat = trim($peniagaData['alamat'] ?? ($_SESSION['peniaga_alamat'] ?? ''));
$profilePoskod = trim((string)($peniagaData['poskod'] ?? ($_SESSION['peniaga_poskod'] ?? '')));
$isPoskodMuar = isPoskodMuar($profilePoskod);
$isLayakMohon = ($isIcJohor && $isPoskodMuar);
$profileGambar = trim($peniagaData['gambar_pemohon'] ?? ($_SESSION['peniaga_gambar_pemohon'] ?? ''));

$isProfileIncomplete = (
    empty($profileNama) ||
    empty($profileNoKp) ||
    strlen($profileCleanNoKp) !== 12 ||
    empty($profileNoTel) ||
    empty($profileAlamat) ||
    empty($profilePoskod) ||
    empty($profileGambar)
);

if (!function_exists('resolveDocUrl')) {
    function resolveDocUrl($docPath) {
        if (empty($docPath)) return '';
        if (strpos($docPath, 'http://') === 0 || strpos($docPath, 'https://') === 0) return $docPath;
        $clean = ltrim($docPath, '/');
        if (strpos($clean, '../') === 0) {
            $clean = substr($clean, 3);
        }
        return '../' . $clean;
    }
}


/* =========================================================
   MESSAGE
========================================================= */

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success']);
unset($_SESSION['error']);

/* =========================================================
   CHECK PERMOHONAN BAZAR STATUS
========================================================= */

date_default_timezone_set('Asia/Kuala_Lumpur');

$permohonanDibuka = false;
$tarikhMulaPermohonan = null;
$masaMulaPermohonan = null;
$tarikhTutupPermohonan = null;
$masaTutupPermohonan = null;

// Semak tetapan tarikh daripada tetapan_permohonan (utamakan sesi tahun terkini supaya status Tidak Aktif terus mengunci permohonan)
$tetapanQuery = $conn->query("
    SELECT
        tahun,
        tarikh_mula,
        masa_mula,
        tarikh_tutup,
        masa_tutup,
        status
    FROM tetapan_permohonan
    ORDER BY tahun DESC
    LIMIT 1
");

if ($tetapanQuery && $tetapanQuery->num_rows > 0) {
    $tetapanData = $tetapanQuery->fetch_assoc();
    $tarikhMulaPermohonan = $tetapanData['tarikh_mula'];
    $masaMulaPermohonan = $tetapanData['masa_mula'];
    $tarikhTutupPermohonan = $tetapanData['tarikh_tutup'];
    $masaTutupPermohonan = $tetapanData['masa_tutup'];
    $tahunBazar = (int) $tetapanData['tahun'];
    $statusTetapan = $tetapanData['status'];

    $sekarang = new DateTime();
    $tarikhMula = new DateTime(
        $tarikhMulaPermohonan . ' ' . $masaMulaPermohonan
    );
    $tarikhTutup = new DateTime(
        $tarikhTutupPermohonan . ' ' . $masaTutupPermohonan
    );

    $permohonanDibuka = (
        $statusTetapan === 'Aktif' &&
        $sekarang >= $tarikhMula &&
        $sekarang <= $tarikhTutup
    );
} else {
    // Fallback ke jadual maklumat sekiranya tiada dalam tetapan_permohonan
    $maklumatQuery = $conn->query("
        SELECT
            tarikh_mula,
            masa_mula,
            tarikh_tutup,
            masa_tutup,
            status
        FROM maklumat
        ORDER BY id DESC
        LIMIT 1
    ");

    if ($maklumatQuery && $maklumatQuery->num_rows > 0) {
        $maklumat = $maklumatQuery->fetch_assoc();
        $tarikhMulaPermohonan = $maklumat['tarikh_mula'];
        $masaMulaPermohonan = $maklumat['masa_mula'];
        $tarikhTutupPermohonan = $maklumat['tarikh_tutup'];
        $masaTutupPermohonan = $maklumat['masa_tutup'];
        $statusMaklumat = $maklumat['status'];
        $tahunBazar = (int) date(
            'Y',
            strtotime($tarikhMulaPermohonan)
        );

        $sekarang = new DateTime();
        $tarikhMula = new DateTime(
            $tarikhMulaPermohonan . ' ' . $masaMulaPermohonan
        );
        $tarikhTutup = new DateTime(
            $tarikhTutupPermohonan . ' ' . $masaTutupPermohonan
        );

        $permohonanDibuka = (
            $statusMaklumat === 'Aktif' &&
            $sekarang >= $tarikhMula &&
            $sekarang <= $tarikhTutup
        );
    }
}

/* =========================================================
   CLOSED APPLICATION MESSAGE
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$permohonanDibuka) {
    $errorMessage = 'Permohonan Tutup.';
}
/* =========================================================
   FORM VALUES (AUTO-ISI MAKLUMAT PENIAGA & DIKUNCI DARI PROFIL)
========================================================= */

// Maklumat nama, no_kp, no_telefon dan alamat sentiasa diambil terus daripada profil peniaga dan dikunci
$nama_penuh = $profileNama;
$no_kp = $profileNoKp;
$clean_no_kp = $profileCleanNoKp;
$no_telefon = $profileNoTel;
$alamat = $profileAlamat;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $tarikh_suntikan = '';
    $opt_ssm = '';
    $opt_tifoid = '';
    $opt_makanan = '';
} else {
    $alamat = !empty($profileAlamat) ? $profileAlamat : trim($_POST['alamat'] ?? '');
    $tarikh_suntikan = trim($_POST['tarikh_suntikan'] ?? '');
    $opt_ssm = trim($_POST['opt_ssm'] ?? '');
    $opt_tifoid = trim($_POST['opt_tifoid'] ?? '');
    $opt_makanan = trim($_POST['opt_makanan'] ?? '');
}


$lokasi_bazar = '';
$kategori_jualan = '';
$jenis_kategori_jualan = '';

$pengakuan = false;
$lokasi_id = '';
$lokasiList = [];

$tahunBazarVal = !empty($tahunBazar) ? (int)$tahunBazar : (int)date('Y');
$tahunBazar = $tahunBazarVal;

/* =========================================================
   SEMAK HAD 1 PERMOHONAN SETAHUN BAGI SETIAP NO. KP (IC)
========================================================= */
$sudahMohonTahunIni = false;
$permohonanSediaAda = null;

if (!empty($profileCleanNoKp) && strlen($profileCleanNoKp) === 12) {
    $dupStmt = $conn->prepare("
        SELECT id, no_rujukan, lokasi_bazar, pilihan_petak, kategori_jualan, status, created_at, tahun_bazar
        FROM permohonan_bazar
        WHERE REPLACE(REPLACE(TRIM(COALESCE(no_kp, '')), '-', ''), ' ', '') = ?
          AND COALESCE(tahun_bazar, YEAR(created_at)) = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    if ($dupStmt) {
        $dupStmt->bind_param("si", $profileCleanNoKp, $tahunBazarVal);
        $dupStmt->execute();
        $dupRes = $dupStmt->get_result();
        if ($dupRes && $dupRes->num_rows > 0) {
            $sudahMohonTahunIni = true;
            $permohonanSediaAda = $dupRes->fetch_assoc();
        }
        $dupStmt->close();
    }
}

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

$pilihan_petak = '1 Petak';
// Auto-select lokasi jika dihantar melalui URL (?lokasi_id=X atau ?lokasi=Nama)
if (isset($_GET['lokasi_id']) && (int)$_GET['lokasi_id'] > 0) {
    $lokasi_id = (int)$_GET['lokasi_id'];
} elseif (isset($_GET['lokasi'])) {
    $paramLokasi = trim($_GET['lokasi']);
    foreach ($lokasiList as $lokItem) {
        if (strcasecmp($lokItem['nama_lokasi'], $paramLokasi) === 0 || (string)$lokItem['id'] === $paramLokasi) {
            $lokasi_id = (int)$lokItem['id'];
            break;
        }
    }
}

// Laraskan nilai awal pilihan petak dan id lokasi untuk paparan dropdown
$selectedLokasiId = (int)$lokasi_id;

/* =========================================================
   SUBMIT FORM
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $permohonanDibuka
) {
    // Kunci nilai nama, no_kp dan no_telefon daripada profil peniaga
    $nama_penuh = $profileNama;
    $no_kp = $profileNoKp;
    $clean_no_kp = $profileCleanNoKp;
    $no_telefon = $profileNoTel;

    $alamat = trim($_POST['alamat'] ?? '');
    $tarikh_suntikan = trim($_POST['tarikh_suntikan'] ?? '');

    $opt_ssm = trim($_POST['opt_ssm'] ?? '');
    $opt_tifoid = trim($_POST['opt_tifoid'] ?? '');
    $opt_makanan = trim($_POST['opt_makanan'] ?? '');

    $lokasi_id = (int)($_POST['lokasi_id'] ?? 0);
    $pilihan_petak = trim($_POST['pilihan_petak'] ?? '1 Petak');

    $lokasi_bazar = '';

    if ($lokasi_id > 0) {
        $lokasiStmt = $conn->prepare("
        SELECT nama_lokasi
        FROM lokasi_bazar
        WHERE id = ?
          AND aktif = 1
        LIMIT 1
    ");

        $lokasiStmt->bind_param("i", $lokasi_id);
        $lokasiStmt->execute();

        $lokasiResult = $lokasiStmt->get_result();

        if ($lokasiRow = $lokasiResult->fetch_assoc()) {
            $lokasi_bazar = $lokasiRow['nama_lokasi'];
        }

        $lokasiStmt->close();
    }

    $kategori_jualan =
        trim($_POST['kategori_jualan'] ?? '');

    $jenis_kategori_jualan =
        trim($_POST['jenis_kategori_jualan'] ?? '');

    $pengakuan =
        isset($_POST['pengakuan']);


    /* =====================================================
       REQUIRED FIELD
    ===================================================== */

    $isPetakBerbakar = (stripos($pilihan_petak, 'Berbakar') !== false);
    $senaraiKategoriSah = $isPetakBerbakar ? ['Makanan Berbakar'] : ['Makanan Tidak Berbakar', 'Minuman'];

    if (!verifyCsrfToken()) {
        $errorMessage = 'Sesi borang tidak sah atau telah tamat tempoh. Sila muat semula halaman dan cuba lagi.';
    } elseif ($sudahMohonTahunIni) {
        $noRujInfo = !empty($permohonanSediaAda['no_rujukan']) ? ' (No. Rujukan: ' . $permohonanSediaAda['no_rujukan'] . ')' : '';
        $errorMessage = 'Anda telah menghantar permohonan bagi tahun ' . $tahunBazarVal . $noRujInfo . '. Setiap No. Kad Pengenalan hanya dibenarkan membuat satu (1) permohonan sahaja bagi setiap tahun.';
    } elseif ($isProfileIncomplete) {
        $errorMessage =
            'Maklumat profil anda (Nama Penuh, No. Kad Pengenalan 12 digit, No. Telefon, Alamat, atau Gambar Pemohon) belum lengkap. Sila muat naik gambar dan lengkapkan maklumat anda di <a href="profil.php" style="text-decoration: underline; font-weight: bold; color: inherit;">Profil Saya</a> terlebih dahulu sebelum membuat permohonan.';
    } elseif (
        $nama_penuh === '' ||
        $no_kp === '' ||
        $alamat === '' ||
        $no_telefon === '' ||
        $lokasi_id <= 0 ||
        $kategori_jualan === '' ||
        $jenis_kategori_jualan === '' ||
        $opt_ssm === '' ||
        $opt_tifoid === '' ||
        $opt_makanan === ''
    ) {
        $errorMessage =
            'Sila lengkapkan semua maklumat yang diperlukan (termasuk pilihan dokumen sokongan Ya/Tidak).';
    } elseif (!in_array($kategori_jualan, $senaraiKategoriSah, true)) {
        $errorMessage = $isPetakBerbakar
            ? 'Bagi petak Berbakar (1 Petak), kategori jualan mestilah Makanan Berbakar sahaja.'
            : 'Bagi pilihan 1 Petak atau 2 Petak, kategori jualan hanya dibenarkan Makanan Tidak Berbakar atau Minuman sahaja.';
    } elseif (strlen($clean_no_kp) !== 12 || !preg_match('/^\d{6}-\d{2}-\d{4}$/', $no_kp)) {
        $errorMessage =
            'Format No. Kad Pengenalan profil anda tidak sah. Sila kemaskini di Profil Saya menggunakan format XXXXXX-01-XXXX.';
    } elseif (!isJohorIc($no_kp)) {
        $errorMessage =
            'Maaf, permohonan Bazar Ramadan MPM hanya dibenarkan untuk pemegang No. Kad Pengenalan kod negeri 01 (XXXXXX-01-XXXX) sahaja.';
    } elseif (!isPoskodMuar($profilePoskod)) {
        $errorMessage =
            'Maaf, permohonan Bazar Ramadan MPM hanya dibenarkan untuk pemohon berposkod Daerah Muar sahaja (84000, 84010, 84030, 84040, 84050, 84060, 84100, 84150, 84160, 84200, 84300, 84500, 84600, 84610, 83600). Sila kemaskini poskod anda di Profil Saya.';
    } elseif ($opt_tifoid === 'Ya' && $tarikh_suntikan === '') {

        $errorMessage =
            'Sila nyatakan Tarikh Suntikan Anti-Tifoid jika anda mempunyai suntikan anti-tifoid.';
    } elseif (!$pengakuan) {

        $errorMessage =
            'Sila tandakan pengakuan sebelum menghantar permohonan.';
    } else {

        /* =================================================
           REQUIRED FILES (DINAMIK MENGIKUT PILIHAN YA/TIDAK)
        ================================================= */

        $requiredFiles = [
            'no_kp_pdf' => 'Salinan MyKad'
        ];

        // Gambar pemohon diambil terus daripada profil akaun peniaga
        if (empty($profileGambar)) {
            $fileError = 'Gambar Pemohon belum dimuat naik di profil anda. Sila muat naik gambar di <a href="profil.php" style="text-decoration: underline; font-weight: bold; color: inherit;">Profil Saya</a> terlebih dahulu.';
        }

        if ($opt_ssm === 'Ya') {
            $requiredFiles['ssm_pdf'] = 'Salinan SSM Lengkap (Hanya didaftarkan di Muar)';
        }

        if ($opt_tifoid === 'Ya') {
            $requiredFiles['buku_suntikan_tifoid_pdf'] = 'Buku Suntikan Anti-Tifoid';
        }

        if ($opt_makanan === 'Ya') {
            $requiredFiles['sijil_pengendali_makanan_pdf'] = 'Sijil Pengendali Makanan';
        }


        $fileError = '';


        /* =================================================
           CHECK REQUIRED FILES
        ================================================= */

        foreach ($requiredFiles as $field => $label) {

            if (
                !isset($_FILES[$field]) ||
                $_FILES[$field]['error'] !== UPLOAD_ERR_OK
            ) {

                $fileError =
                    'Sila muat naik: ' . $label . '.';

                break;
            }
        }


        if ($fileError !== '') {

            $errorMessage = $fileError;
        } else {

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

                mkdir(
                    $uploadDir,
                    0755,
                    true
                );
            }

            /* =================================================
               FILE VALIDATION
            ================================================= */

            $uploadedFiles = [];

            foreach ($requiredFiles as $field => $label) {

                $file =
                    $_FILES[$field];

                /* FILE SIZE */
                $isImage = ($field === 'gambar_pemohon');
                $currentMax = ($isImage || $field === 'no_kp_pdf') ? (5 * 1024 * 1024) : (10 * 1024 * 1024);
                $limitText = ($isImage || $field === 'no_kp_pdf') ? '5MB' : '10MB';

                if ($file['size'] > $currentMax) {

                    $errorMessage =
                        $label .
                        ' tidak boleh melebihi ' . $limitText . '.';

                    break;
                }


                /* FILE EXTENSION & MIME TYPE */

                $extension =
                    strtolower(
                        pathinfo(
                            $file['name'],
                            PATHINFO_EXTENSION
                        )
                    );

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);

                if ($isImage) {
                    if (!in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                        $errorMessage = $label . ' mestilah dalam format JPG, JPEG atau PNG.';
                        break;
                    }
                    if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
                        $errorMessage = $label . ' mestilah fail imej yang sah (JPG atau PNG).';
                        break;
                    }
                } else {
                    if ($extension !== 'pdf') {
                        $errorMessage = $label . ' mestilah dalam format PDF.';
                        break;
                    }
                    if ($mime !== 'application/pdf') {
                        $errorMessage = $label . ' mestilah fail PDF yang sah.';
                        break;
                    }
                }
            }


            /* =================================================
               MOVE FILES
            ================================================= */

            if ($errorMessage === '') {

                foreach ($requiredFiles as $field => $label) {

                    $file =
                        $_FILES[$field];

                    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                    $safeFileName =
                        preg_replace(
                            '/[^A-Za-z0-9_\-]/',
                            '_',
                            pathinfo(
                                $file['name'],
                                PATHINFO_FILENAME
                            )
                        );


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


                    if (
                        !move_uploaded_file(
                            $file['tmp_name'],
                            $targetPath
                        )
                    ) {

                        $errorMessage =
                            $label .
                            ' gagal dimuat naik.';

                        break;
                    }


                    $uploadedFiles[$field] =
                        '../uploads/permohonan/' .
                        $safeUsername . '/' .
                        $newFileName;
                }
            }


            /* =================================================
   INSERT DATABASE
================================================= */

            if ($errorMessage === '') {

                $generatedNoRujukan = generateNoRujukanPermohonan($conn, $tahunBazar);

                $sql = "

        INSERT INTO permohonan_bazar (

            no_rujukan,
            gmail,
            username,

            gambar_pemohon,
            no_kp_pdf,
            ssm_pdf,
            buku_suntikan_tifoid_pdf,
            sijil_pengendali_makanan_pdf,

            nama_penuh,
            no_kp,
            alamat,
            no_telefon,
            tarikh_suntikan,

            tifoid_status,
            sijil_pengendali_makanan_status,
            ssm_muar_status,

            lokasi_bazar,
            pilihan_petak,
            kategori_jualan,
            jenis_kategori_jualan,

            pengakuan,
            created_at,
            lokasi_id,
            tahun_bazar

        )

        VALUES (

            ?,
            ?,
            ?,

            ?,
            ?,
            ?,
            ?,
            ?,

            ?,
            ?,
            ?,
            ?,
            ?,

            ?,
            ?,
            ?,

            ?,
            ?,
            ?,
            ?,

            ?,
            NOW(),
            ?,
            ?

        )
    ";

                $stmt = $conn->prepare($sql);

                if (!$stmt) {
                    $errorMessage = safeErrorMessage('Ralat pangkalan data. Sila cuba semula.', $conn->error);
                } else {

                    $gambarPemohon =
                        !empty($profileGambar) ? $profileGambar : ($uploadedFiles['gambar_pemohon'] ?? null);

                    $noKpPdf =
                        $uploadedFiles['no_kp_pdf'] ?? null;

                    $ssmPdf =
                        $uploadedFiles['ssm_pdf'] ?? null;

                    $tifoidPdf =
                        $uploadedFiles['buku_suntikan_tifoid_pdf'] ?? null;

                    $foodCertificatePdf =
                        $uploadedFiles['sijil_pengendali_makanan_pdf'] ?? null;

                    $ssmMuarStatus = ($opt_ssm === 'Ya') ? 'Ada' : 'Tiada';
                    $tifoidStatus = ($opt_tifoid === 'Ya') ? 'Ada' : 'Tiada';
                    $sijilMakananStatus = ($opt_makanan === 'Ya') ? 'Ada' : 'Tiada';
                    $tarikhSuntikanVal = ($opt_tifoid === 'Ya' && !empty($tarikh_suntikan)) ? $tarikh_suntikan : null;

                    $pengakuanValue = 1;

                    $stmt->bind_param(
                        "ssssssssssssssssssssiii",

                        $generatedNoRujukan,
                        $gmail,
                        $username,

                        $gambarPemohon,
                        $noKpPdf,
                        $ssmPdf,
                        $tifoidPdf,
                        $foodCertificatePdf,

                        $nama_penuh,
                        $no_kp,
                        $alamat,
                        $no_telefon,
                        $tarikhSuntikanVal,

                        $tifoidStatus,
                        $sijilMakananStatus,
                        $ssmMuarStatus,

                        $lokasi_bazar,
                        $pilihan_petak,
                        $kategori_jualan,
                        $jenis_kategori_jualan,

                        $pengakuanValue,
                        $lokasi_id,
                        $tahunBazar
                    );

                    if ($stmt->execute()) {

                        $newAppId = (int)$stmt->insert_id;

                        require_once __DIR__ . '/../api/email_function.php';

                        sendPermohonanEmail(
                            $gmail,
                            $nama_penuh,
                            'Dihantar',
                            '',
                            '',
                            [
                                'id' => $newAppId,
                                'no_rujukan' => $generatedNoRujukan,
                                'lokasi_bazar' => $lokasi_bazar,
                                'kategori_jualan' => $kategori_jualan,
                                'jenis_kategori_jualan' => $jenis_kategori_jualan,
                                'pilihan_petak' => $pilihan_petak,
                                'tahun_bazar' => $tahunBazar
                            ]
                        );

                        $stmt->close();

                        // Kemaskini rekod peniaga jika no_kp atau no_tel belum disimpan dalam profil
                        $pId = (int)($peniagaData['id_peniaga'] ?? ($_SESSION['peniaga_id'] ?? 0));
                        if ($pId > 0 || !empty($gmail)) {
                            $upP = $conn->prepare("
                                UPDATE peniaga 
                                SET no_kp = COALESCE(NULLIF(no_kp, ''), ?), 
                                    no_tel = COALESCE(NULLIF(no_tel, ''), ?) 
                                WHERE id_peniaga = ? OR (email = ? AND email != '')
                            ");
                            if ($upP) {
                                $upP->bind_param("ssis", $no_kp, $no_telefon, $pId, $gmail);
                                $upP->execute();
                                $upP->close();
                                $_SESSION['peniaga_no_kp'] = $no_kp;
                                $_SESSION['user_no_kp']    = $no_kp;
                                $_SESSION['peniaga_tel']   = $no_telefon;
                            }
                        }

                        $_SESSION['success'] =
                            'Permohonan anda telah berjaya dihantar. Sebarang makluman lanjut mengenai permohonan akan dimaklumkan melalui e-mel. Sila pastikan alamat e-mel anda sentiasa aktif dan semak peti masuk serta folder spam/junk.';

                        header(
                            'Location: permohonan.php'
                        );

                        exit;
                    } else {
                        $errorMessage = safeErrorMessage('Permohonan gagal dihantar. Sila cuba semula.', $stmt->error);

                        $stmt->close();
                    }
                }
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <title>Permohonan Petak | SMART BAZAR@MUAR</title>

    <meta name="description"
        content="SMART BAZAR@MUAR - Sistem Permohonan Petak Bazar Ramadan Majlis Perbandaran Muar.">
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
            font-family: 'Outfit', sans-serif;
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
            vertical-align: middle;
        }



        .permohonan-page {
            padding: 30px 4% 80px;
            background: #f8fafc;
            min-height: 100vh;
        }


        .permohonan-container {
            max-width: 1100px;
            margin: auto;
        }



        .permohonan-header {
            text-align: center;
            margin-bottom: 35px;
        }


        .permohonan-header h1 {
            margin: 0 0 10px;
            color: #0f172a;
            font-size: 2.1rem;
            font-weight: 800;
            line-height: 1.2;
        }


        .permohonan-header p {
            margin: 0;
            color: #64748b;
            font-size: 0.95rem;
            line-height: 1.6;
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
                0 0 0 3px rgba(22, 140, 131, 0.08);
        }


        .form-help {

            margin-top: 6px;

            color: #8a9597;

            font-size: 12px;

            line-height: 1.5;
        }



        .file-list {

            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 18px;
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
                    Permohonan Bazar Ramadan <?= !empty($tahunBazar) ? htmlspecialchars($tahunBazar) : date('Y') ?>
                </h1>

                <p>
                    Sila lengkapkan maklumat dan muat naik dokumen
                    yang diperlukan untuk membuat permohonan petak
                    Bazar Ramadan <?= !empty($tahunBazar) ? htmlspecialchars($tahunBazar) : date('Y') ?>.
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

            <?php if (!$permohonanDibuka): ?>

                <div class="form-card" style="
        text-align: center;
        padding: 50px 25px;
    ">

                    <i class="bi bi-calendar-x" style="
            font-size: 48px;
            color: #dc3545;
            display: block;
            margin-bottom: 15px;
        "></i>

                    <h2 style="
            color: #263746;
            margin-bottom: 12px;
        ">
                        Permohonan Tutup
                    </h2>

                    <?php
                    $tarikhMulaFormatted = '';
                    if (!empty($tarikhMulaPermohonan)) {
                        $tarikhMulaFormatted = date('d/m/Y', strtotime($tarikhMulaPermohonan));
                        if (!empty($masaMulaPermohonan)) {
                            $tarikhMulaFormatted .= ' (' . date('h:i A', strtotime($masaMulaPermohonan)) . ')';
                        }
                    }
                    ?>

                    <p style="
            color: #687477;
            font-size: 15px;
            line-height: 1.6;
            max-width: 620px;
            margin: 0 auto 15px auto;
        ">
                        Maaf, permohonan Bazar Ramadan tidak dibuka buat masa ini, sila tunggu permohonan pada <?php if (!empty($tarikhMulaFormatted)): ?><strong style="color: #0f766e; white-space: nowrap;"><?= htmlspecialchars($tarikhMulaFormatted) ?></strong><?php else: ?><strong>tarikh yang akan ditetapkan oleh staf MPM</strong><?php endif; ?>.
                    </p>

                    <?php if ($tarikhTutupPermohonan && $masaTutupPermohonan): ?>

                        <p style="color: #687477; font-size: 14px;">
                            Tarikh Tutup Permohonan:
                            <strong>
                                <?php
                                echo date(
                                    'd/m/Y',
                                    strtotime($tarikhTutupPermohonan)
                                );
                                ?>
                            </strong>
                            pada
                            <strong>
                                <?php
                                echo date(
                                    'h:i A',
                                    strtotime($masaTutupPermohonan)
                                );
                                ?>
                            </strong>
                        </p>

                    <?php endif; ?>

                    <a href="dashboard.php" class="submit-button"
                        style="margin-top: 20px; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                        <i class="bi bi-house"></i>
                        Kembali ke Utama
                    </a>

                </div>

            <?php elseif ($sudahMohonTahunIni): ?>

                <div class="form-card" style="
        text-align: center;
        padding: 48px 25px;
    ">

                    <div style="width: 72px; height: 72px; border-radius: 50%; background: #ecfdf5; border: 2px solid #a7f3d0; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 18px;">
                        <i class="bi bi-patch-check-fill" style="font-size: 36px; color: #059669;"></i>
                    </div>

                    <h2 style="color: #0f172a; margin-bottom: 10px; font-weight: 700;">
                        Permohonan Tahun <?= (int)$tahunBazarVal ?> Telah Dihantar
                    </h2>

                    <p style="
            color: #475569;
            font-size: 15px;
            line-height: 1.65;
            max-width: 620px;
            margin: 0 auto 22px auto;
        ">
                        Setiap No. Kad Pengenalan (<strong><?= htmlspecialchars($profileNoKp) ?></strong>) hanya dibenarkan membuat <strong>satu (1) permohonan sahaja bagi setiap tahun</strong>. Rekod permohonan anda bagi tahun <strong><?= (int)$tahunBazarVal ?></strong> telah didaftarkan dalam sistem.
                    </p>

                    <?php if ($permohonanSediaAda): ?>
                        <div style="max-width: 540px; margin: 0 auto 24px auto; background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 22px; text-align: left; font-size: 14px;">
                            <div style="display: grid; grid-template-columns: 140px 1fr; row-gap: 10px; column-gap: 10px;">
                                <?php if (!empty($permohonanSediaAda['no_rujukan'])): ?>
                                    <span style="color: #64748b; font-weight: 600;">No. Rujukan</span>
                                    <strong style="color: #0f172a;"><?= htmlspecialchars($permohonanSediaAda['no_rujukan']) ?></strong>
                                <?php endif; ?>
                                <span style="color: #64748b; font-weight: 600;">Lokasi Bazar</span>
                                <strong style="color: #0f172a;"><?= htmlspecialchars($permohonanSediaAda['lokasi_bazar'] ?? '-') ?></strong>
                                <span style="color: #64748b; font-weight: 600;">Pilihan Petak</span>
                                <span style="color: #334155;"><?= htmlspecialchars($permohonanSediaAda['pilihan_petak'] ?? '-') ?></span>
                                <span style="color: #64748b; font-weight: 600;">Status Semasa</span>
                                <span>
                                    <span style="display: inline-block; background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 12.5px; padding: 3px 10px; border-radius: 999px;">
                                        <?= htmlspecialchars($permohonanSediaAda['status'] ?? 'Menunggu Semakan') ?>
                                    </span>
                                </span>
                                <?php if (!empty($permohonanSediaAda['created_at'])): ?>
                                    <span style="color: #64748b; font-weight: 600;">Tarikh Mohon</span>
                                    <span style="color: #334155;"><?= date('d/m/Y h:i A', strtotime($permohonanSediaAda['created_at'])) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div style="display: flex; align-items: center; justify-content: center; gap: 12px; flex-wrap: wrap;">
                        <a href="sejarah.php" class="submit-button"
                            style="margin-top: 0; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                            <i class="bi bi-clock-history"></i>
                            Lihat Sejarah Permohonan
                        </a>
                        <a href="dashboard.php"
                            style="padding: 12px 22px; border-radius: 10px; background: #f1f5f9; color: #334155; font-weight: 600; font-size: 14.5px; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 1px solid #cbd5e1;">
                            <i class="bi bi-house"></i>
                            Kembali ke Utama
                        </a>
                    </div>

                </div>

            <?php elseif (!$isProfileIncomplete && !$isLayakMohon): ?>

                <div class="form-card" style="
        text-align: center;
        padding: 48px 25px;
    ">

                    <div style="width: 72px; height: 72px; border-radius: 50%; background: #fef2f2; border: 2px solid #fecaca; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 18px;">
                        <i class="bi bi-shield-exclamation" style="font-size: 36px; color: #dc2626;"></i>
                    </div>

                    <h2 style="color: #0f172a; margin-bottom: 10px; font-weight: 700;">
                        Tidak Memenuhi Syarat Kelayakan Memohon
                    </h2>

                    <p style="
            color: #475569;
            font-size: 15px;
            line-height: 1.65;
            max-width: 640px;
            margin: 0 auto 20px auto;
        ">
                        Maaf, permohonan Bazar Ramadan MPM hanya terbuka kepada pemohon yang memenuhi <strong>kedua-dua syarat</strong> berikut: No. Kad Pengenalan kod negeri <strong>01 (XXXXXX-01-XXXX)</strong> dan beralamat poskod <strong>Daerah Muar</strong> sahaja.
                    </p>

                    <div style="max-width: 560px; margin: 0 auto 24px auto; background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 18px 22px; text-align: left; font-size: 14px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding-bottom: 12px; margin-bottom: 12px; border-bottom: 1px solid #e2e8f0;">
                            <div>
                                <div style="font-weight: 700; color: #0f172a;">1. No. Kad Pengenalan (Kod 01)</div>
                                <div style="color: #64748b; font-size: 13px;">Profil anda: <strong style="font-family: monospace; color: <?= $isIcJohor ? '#047857' : '#b91c1c' ?>;"><?= htmlspecialchars($profileNoKp) ?></strong></div>
                            </div>
                            <?php if ($isIcJohor): ?>
                                <span style="background: #dcfce7; color: #166534; font-weight: 700; font-size: 12.5px; padding: 4px 10px; border-radius: 999px; white-space: nowrap;"><i class="bi bi-check-circle-fill"></i> Layak</span>
                            <?php else: ?>
                                <span style="background: #fee2e2; color: #991b1b; font-weight: 700; font-size: 12.5px; padding: 4px 10px; border-radius: 999px; white-space: nowrap;"><i class="bi bi-x-circle-fill"></i> Bukan Kod 01</span>
                            <?php endif; ?>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                            <div>
                                <div style="font-weight: 700; color: #0f172a;">2. Poskod Daerah Muar</div>
                                <div style="color: #64748b; font-size: 13px;">Profil anda: <strong style="font-family: monospace; color: <?= $isPoskodMuar ? '#047857' : '#b91c1c' ?>;"><?= htmlspecialchars($profilePoskod !== '' ? $profilePoskod : 'Belum diisi') ?></strong></div>
                            </div>
                            <?php if ($isPoskodMuar): ?>
                                <span style="background: #dcfce7; color: #166534; font-weight: 700; font-size: 12.5px; padding: 4px 10px; border-radius: 999px; white-space: nowrap;"><i class="bi bi-check-circle-fill"></i> Layak</span>
                            <?php else: ?>
                                <span style="background: #fee2e2; color: #991b1b; font-weight: 700; font-size: 12.5px; padding: 4px 10px; border-radius: 999px; white-space: nowrap;"><i class="bi bi-x-circle-fill"></i> Bukan Daerah Muar</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$isPoskodMuar): ?>
                            <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed #cbd5e1; font-size: 12.5px; color: #475569; line-height: 1.5;">
                                <strong>Poskod Daerah Muar yang dibenarkan:</strong> 84000, 84010, 84030, 84040, 84050, 84060, 84100, 84150, 84160, 84200, 84300, 84500, 84600, 84610, 83600.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: center; gap: 12px; flex-wrap: wrap;">
                        <a href="profil.php" class="submit-button"
                            style="margin-top: 0; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                            <i class="bi bi-person-gear"></i>
                            Kemaskini Profil Saya
                        </a>
                        <a href="dashboard.php"
                            style="padding: 12px 22px; border-radius: 10px; background: #f1f5f9; color: #334155; font-weight: 600; font-size: 14.5px; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 1px solid #cbd5e1;">
                            <i class="bi bi-house"></i>
                            Kembali ke Utama
                        </a>
                    </div>

                </div>

            <?php else: ?>

                <form
                    method="POST"
                    enctype="multipart/form-data"
                    autocomplete="off">
                    <?= csrfField() ?>



                    <!-- =================================================
                 02 PERSONAL INFORMATION
            ================================================== -->

                    <!-- Peringatan jika profil belum lengkap -->
                    <?php if ($isProfileIncomplete): ?>
                        <div style="background: #fffbeb; border: 1.5px solid #fde68a; border-left: 5px solid #f59e0b; padding: 18px 22px; border-radius: 12px; margin-bottom: 25px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; box-shadow: 0 4px 12px rgba(245, 158, 11, 0.08);">
                            <div style="display: flex; align-items: center; gap: 14px; max-width: 750px;">
                                <div style="width: 44px; height: 44px; border-radius: 50%; background: #fef3c7; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                    <i class="bi bi-exclamation-triangle-fill" style="font-size: 22px; color: #d97706;"></i>
                                </div>
                                <div>
                                    <strong style="color: #92400e; font-size: 15px; display: block; margin-bottom: 4px;">Profil Anda Belum Lengkap!</strong>
                                    <span style="color: #b45309; font-size: 13.5px; line-height: 1.5;">
                                        Maklumat <b>Nama, No. Kad Pengenalan (12 digit), No. Telefon, Alamat, dan Gambar Pemohon</b> adalah wajib dan diambil terus daripada profil akaun anda. Sila muat naik gambar serta lengkapkan profil di <b>Profil Saya</b> terlebih dahulu sebelum membuat permohonan petak.
                                    </span>
                                </div>
                            </div>
                            <a href="profil.php" style="background: #f59e0b; color: #ffffff; font-weight: 700; font-size: 13.5px; padding: 10px 20px; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 2px 6px rgba(245, 158, 11, 0.3); transition: all 0.2s;">
                                <i class="bi bi-person-gear"></i> Lengkapkan Profil &amp; Gambar
                            </a>
                        </div>
                    <?php endif; ?>

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>01</span>

                            <h2>
                                Maklumat Pemohon
                            </h2>

                        </div>

                        <!-- Banner Info Maklumat Dikunci Dari Profil -->
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                            <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; color: #475569;">
                                <i class="bi bi-lock-fill" style="font-size: 17px; color: #0f766e;"></i>
                                <span>Maklumat nama, No. Kad Pengenalan, No. telefon, Alamat, dan Gambar Pemohon diambil secara automatik daripada profil akaun anda dan dikunci. Sekiranya terdapat kesilapan, sila kemaskini di <b>Profil Saya</b>.</span>
                            </div>
                            <a href="profil.php" style="font-size: 12.5px; font-weight: 700; color: #0f766e; text-decoration: underline; display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;">
                                <i class="bi bi-pencil-square"></i> Kemaskini di Profil
                            </a>
                        </div>

                        <!-- Gambar Pemohon dari Profil -->
                        <?php $isPicLocked = !empty($profileGambar); ?>
                        <div style="background: <?= $isPicLocked ? '#f1f5f9' : '#ffffff' ?>; border: 1.5px solid <?= $isPicLocked ? '#cbd5e1' : '#e2e8f0' ?>; border-radius: 10px; padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; <?= $isPicLocked ? 'cursor: not-allowed;' : '' ?>">
                            <div style="display: flex; align-items: center; gap: 14px;">
                                <?php if (!empty($profileGambar)): ?>
                                    <img src="<?= htmlspecialchars(resolveDocUrl($profileGambar)) ?>" alt="Gambar Pemohon" style="width: 58px; height: 58px; border-radius: 10px; object-fit: cover; border: 2px solid <?= $isPicLocked ? '#cbd5e1' : '#0f766e' ?>;">
                                <?php else: ?>
                                    <div style="width: 58px; height: 58px; border-radius: 10px; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; border: 1.5px dashed #f87171;">
                                        <i class="bi bi-camera-slash"></i>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="fw-bold text-dark" style="font-size: 14px;">Gambar Pemohon</span>
                                        <?php if (!empty($profileGambar)): ?>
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
                                        <?php if (!empty($profileGambar)): ?>
                                            Gambar wajah pemohon diambil secara automatik daripada profil akaun anda dan dikunci.
                                        <?php else: ?>
                                            <span class="text-danger fw-semibold">Wajib memuat naik gambar wajah pemohon di profil sebelum menghantar borang.</span>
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
                        <input type="hidden" name="profile_gambar_pemohon" value="<?= htmlspecialchars($profileGambar) ?>">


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
                                    value="<?php
                                            echo htmlspecialchars(
                                                $nama_penuh
                                            );
                                            ?>"
                                    readonly
                                    style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                                    title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya."
                                    required>
                                <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                    <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                                </span>

                            </div>


                            <div class="form-group">

                                <label style="display: flex; align-items: center; justify-content: space-between;">
                                    <span>No. Kad Pengenalan <span class="required">*</span></span>
                                    <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                                </label>

                                <input
                                    type="text"
                                    name="no_kp"
                                    id="no_kp"
                                    class="locked-profile-field"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $no_kp
                                            );
                                            ?>"
                                    placeholder="XXXXXX-01-XXXX"
                                    maxlength="14"
                                    minlength="14"
                                    pattern="[0-9]{6}-01-[0-9]{4}"
                                    inputmode="numeric"
                                    readonly
                                    style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                                    title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya."
                                    required>
                                <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                    <i class="bi bi-info-circle"></i> Diambil dari profil akaun (format XXXXXX-01-XXXX). <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                                </span>

                            </div>


                            <div class="form-group">

                                <label style="display: flex; align-items: center; justify-content: space-between;">
                                    <span>No. Telefon <span class="required">*</span></span>
                                    <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                                </label>

                                <input
                                    type="tel"
                                    name="no_telefon"
                                    class="locked-profile-field"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $no_telefon
                                            );
                                            ?>"
                                    placeholder="Contoh: 0123456789"
                                    readonly
                                    style="background-color: #f1f5f9; cursor: not-allowed; border-color: #cbd5e1; color: #334155; font-weight: 500;"
                                    title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya."
                                    required>
                                <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                    <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                                </span>

                            </div>


                            <div class="form-group full">

                                <label style="display: flex; align-items: center; justify-content: space-between;">
                                    <span>Alamat Kediaman / Surat-menyurat <span class="required">*</span></span>
                                    <span style="font-size: 11px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 2px 7px; border-radius: 4px;"><i class="bi bi-lock-fill"></i> Terkunci</span>
                                </label>

                                <textarea
                                    name="alamat"
                                    class="locked-profile-field"
                                    readonly
                                    style="background-color: #f1f5f9; cursor: not-allowed; color: #334155; font-weight: 500;"
                                    title="Maklumat ini dikunci. Sila kemaskini di Profil Saya jika ingin mengubahnya."
                                    placeholder="Alamat akan diambil dari profil anda"
                                    required><?php
                                                echo htmlspecialchars(
                                                    $alamat
                                                );
                                                ?></textarea>
                                <span style="font-size: 11px; color: #64748b; margin-top: 4px; display: block;">
                                    <i class="bi bi-info-circle"></i> Diambil dari profil akaun. <a href="profil.php" style="color: #0d9488; text-decoration: underline;">Ubah di Profil</a>
                                </span>

                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                 03 DOCUMENTS
            ================================================== -->

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>02</span>

                            <h2>
                                Dokumen Sokongan
                            </h2>

                        </div>


                        <div class="file-list">
                            <div class="file-group">

                                <label>
                                    Salinan MyKad
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="file"
                                    name="no_kp_pdf"
                                    accept=".pdf,application/pdf"
                                    required>

                                <div class="file-note">
                                    PDF sahaja, maksimum 5MB.
                                </div>

                            </div>

                            <div class="file-group">

                                <label>
                                    Salinan SSM Lengkap (Hanya didaftarkan di Muar)
                                    <span class="required">*</span>
                                </label>

                                <div style="margin-bottom: 12px; display: flex; gap: 16px; align-items: center; background: #ffffff; padding: 10px 14px; border-radius: 8px; border: 1px solid #dce6e4;">
                                    <span style="font-size: 13px; font-weight: 700; color: #263746;">Ada Dokumen SSM? <span class="required">*</span></span>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_ssm" value="Ya" <?= $opt_ssm === 'Ya' ? 'checked' : '' ?> required onchange="toggleDocUpload('ssm', this.value)">
                                        Ya
                                    </label>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_ssm" value="Tidak" <?= $opt_ssm === 'Tidak' ? 'checked' : '' ?> required onchange="toggleDocUpload('ssm', this.value)">
                                        Tidak
                                    </label>
                                </div>

                                <div id="container_ssm" style="display: <?= $opt_ssm === 'Ya' ? 'block' : 'none' ?>;">
                                    <input
                                        type="file"
                                        name="ssm_pdf"
                                        id="ssm_pdf"
                                        accept=".pdf,application/pdf"
                                        <?= $opt_ssm === 'Ya' ? 'required' : '' ?>>

                                    <div class="file-note">
                                        Sila muat naik salinan lengkap SSM dalam satu fail PDF, termasuk semua muka surat.
                                        PDF sahaja, maksimum 10MB.
                                    </div>
                                </div>

                            </div>


                            <div class="file-group">

                                <label>
                                    Buku Suntikan Anti-Tifoid
                                    <span class="required">*</span>
                                </label>

                                <div style="margin-bottom: 12px; display: flex; gap: 16px; align-items: center; background: #ffffff; padding: 10px 14px; border-radius: 8px; border: 1px solid #dce6e4;">
                                    <span style="font-size: 13px; font-weight: 700; color: #263746;">Ada Suntikan Anti-Tifoid? <span class="required">*</span></span>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_tifoid" value="Ya" <?= $opt_tifoid === 'Ya' ? 'checked' : '' ?> required onchange="toggleDocUpload('tifoid', this.value)">
                                        Ya
                                    </label>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_tifoid" value="Tidak" <?= $opt_tifoid === 'Tidak' ? 'checked' : '' ?> required onchange="toggleDocUpload('tifoid', this.value)">
                                        Tidak
                                    </label>
                                </div>

                                <div id="container_tifoid" style="display: <?= $opt_tifoid === 'Ya' ? 'block' : 'none' ?>;">
                                    <input
                                        type="file"
                                        name="buku_suntikan_tifoid_pdf"
                                        id="buku_suntikan_tifoid_pdf"
                                        accept=".pdf,application/pdf"
                                        <?= $opt_tifoid === 'Ya' ? 'required' : '' ?>>

                                    <div class="file-note">
                                        PDF sahaja, maksimum 10MB.
                                    </div>

                                    <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed #cbd5e1;">
                                        <label for="tarikh_suntikan" style="display: block; font-size: 13px; font-weight: 700; color: #263746; margin-bottom: 6px;">
                                            Tarikh Suntikan Anti-Tifoid
                                            <span class="required">*</span>
                                        </label>
                                        <input
                                            type="date"
                                            name="tarikh_suntikan"
                                            id="tarikh_suntikan"
                                            value="<?php echo htmlspecialchars($tarikh_suntikan); ?>"
                                            <?= $opt_tifoid === 'Ya' ? 'required' : '' ?>
                                            style="width: 100%; padding: 8px 12px; border: 1px solid #dce6e4; border-radius: 8px; font-size: 13px; box-sizing: border-box; background: #fff;">
                                        <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                                            Sila nyatakan tarikh suntikan anti-tifoid yang tercatat dalam buku suntikan anti-tifoid.
                                        </div>
                                    </div>
                                </div>

                            </div>


                            <div class="file-group">

                                <label>
                                    Sijil Pengendali Makanan
                                    <span class="required">*</span>
                                </label>

                                <div style="margin-bottom: 12px; display: flex; gap: 16px; align-items: center; background: #ffffff; padding: 10px 14px; border-radius: 8px; border: 1px solid #dce6e4;">
                                    <span style="font-size: 13px; font-weight: 700; color: #263746;">Ada Sijil Pengendali Makanan? <span class="required">*</span></span>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_makanan" value="Ya" <?= $opt_makanan === 'Ya' ? 'checked' : '' ?> required onchange="toggleDocUpload('makanan', this.value)">
                                        Ya
                                    </label>
                                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin: 0; cursor: pointer; color: #0f172a; font-weight: 600;">
                                        <input type="radio" name="opt_makanan" value="Tidak" <?= $opt_makanan === 'Tidak' ? 'checked' : '' ?> required onchange="toggleDocUpload('makanan', this.value)">
                                        Tidak
                                    </label>
                                </div>

                                <div id="container_makanan" style="display: <?= $opt_makanan === 'Ya' ? 'block' : 'none' ?>;">
                                    <input
                                        type="file"
                                        name="sijil_pengendali_makanan_pdf"
                                        id="sijil_pengendali_makanan_pdf"
                                        accept=".pdf,application/pdf"
                                        <?= $opt_makanan === 'Ya' ? 'required' : '' ?>>

                                    <div class="file-note">
                                        PDF sahaja, maksimum 10MB.
                                    </div>
                                </div>

                            </div>

                        </div>

                    </div>
                    <!-- =================================================
                 05 BAZAR INFORMATION
            ================================================== -->

                    <div class="form-card">

                        <div class="form-section-title">

                            <span>03</span>

                            <h2>
                                Maklumat Bazar
                            </h2>

                        </div>


                        <div class="form-grid">


                            <div class="form-group">

                                <label for="lokasi_id">
                                    Lokasi Bazar
                                    <span class="required">*</span>
                                    <?php if (!empty($lokasi_id) && isset($_GET['lokasi_id'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success ms-2" style="font-size:0.75rem; font-weight:600; padding:2px 8px; border-radius:6px;">
                                            <i class="bi bi-check-circle-fill me-1"></i> Tapak Dipilih
                                        </span>
                                    <?php endif; ?>
                                </label>

                                <select name="lokasi_id" id="lokasi_id" required onchange="updatePilihanPetak()">

                                    <option value="">
                                        -- Sila Pilih Lokasi Bazar --
                                    </option>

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
                                    Pilih lokasi bazar yang ingin dipohon.
                                </div>

                            </div>


                            <div class="form-group">

                                <label for="pilihan_petak">
                                    Pilihan Petak
                                    <span class="required">*</span>
                                    <span id="petakBadge" class="badge bg-primary-subtle text-primary border border-primary ms-1" style="font-size:0.75rem; font-weight:600; padding:2px 8px; border-radius:6px; display:none;"></span>
                                </label>

                                <select name="pilihan_petak" id="pilihan_petak" required onchange="handlePetakSelectionChange()">
                                    <option value="">-- Sila Pilih Lokasi Terlebih Dahulu --</option>
                                </select>

                                <div class="form-help" id="helpPilihanPetak">
                                    Pilih saiz atau jenis petak jualan.
                                </div>

                            </div>


                            <div class="form-group">

                                <label>
                                    Kategori Jualan
                                    <span class="required">*</span>
                                </label>

                                <select
                                    name="kategori_jualan"
                                    id="kategori_jualan"
                                    required>

                                    <option value="">
                                        -- Sila Pilih --
                                    </option>

                                    <option
                                        value="Makanan Berbakar"
                                        <?php
                                        echo $kategori_jualan === 'Makanan Berbakar'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Makanan Berbakar
                                    </option>

                                    <option
                                        value="Makanan Tidak Berbakar"
                                        <?php
                                        echo $kategori_jualan === 'Makanan Tidak Berbakar'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Makanan Tidak Berbakar
                                    </option>

                                    <option
                                        value="Minuman"
                                        <?php
                                        echo $kategori_jualan === 'Minuman'
                                            ? 'selected'
                                            : '';
                                        ?>>
                                        Minuman
                                    </option>
                                </select>

                            </div>


                            <div class="form-group">

                                <label>
                                    Jenis Kategori Jualan
                                    <span class="required">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="jenis_kategori_jualan"
                                    value="<?php
                                            echo htmlspecialchars(
                                                $jenis_kategori_jualan
                                            );
                                            ?>"
                                    placeholder="Contoh: AYAM GUNTING,KEROPOK LEKOR & SOSEJ THAI KUKUS"
                                    required>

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
                                            <?php
                                            echo $pengakuan
                                                ? 'checked'
                                                : '';
                                            ?>
                                            required>
                                        <span>
                                            Saya mengaku bahawa semua maklumat yang diberikan adalah benar dan dokumen yang dimuat naik adalah sah. Saya bersetuju dengan syarat-syarat permohonan Bazar Ramadan yang telah ditetapkan oleh Majlis Perbandaran Muar.
                                        </span>
                                    </label>
                                </div>
                            </div>

                        </div>

                        <div class="submit-area" style="margin-top: 22px; text-align: center;">

                            <?php if ($isProfileIncomplete): ?>
                                <a href="profil.php"
                                   class="submit-button"
                                   style="background: #d97706; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 4px 14px rgba(217, 119, 6, 0.3); padding: 10px 22px; font-size: 13.5px;">
                                    <i class="bi bi-person-fill-gear"></i>
                                    Sila Lengkapkan Profil &amp; Gambar Dahulu
                                </a>
                                <div class="submit-note" style="color: #dc2626; font-weight: 600; margin-top: 8px; font-size: 12px;">
                                    <i class="bi bi-lock-fill me-1"></i>
                                    Permohonan tidak dapat dihantar kerana profil anda belum lengkap (No. KP / No. Tel / Alamat / Gambar Pemohon). Sila klik butang di atas untuk melengkapkan profil di Profil Saya.
                                </div>
                            <?php else: ?>
                                <button
                                    type="submit"
                                    class="submit-button"
                                    style="padding: 11px 28px; font-size: 14px; border-radius: 8px;">
                                    <i class="bi bi-send me-1"></i> Hantar Permohonan
                                </button>
                                <div class="submit-note" style="margin-top: 8px; font-size: 12px; color: #64748b;">
                                    Sila semak semua maklumat sebelum menghantar permohonan.
                                </div>
                            <?php endif; ?>

                        </div>

                    </div>


                </form>
            <?php endif; ?>
        </div>

    </main>


    <script>
    function toggleDocUpload(type, val) {
        const container = document.getElementById('container_' + type);
        if (!container) return;
        if (val === 'Ya') {
            container.style.display = 'block';
            const fileInput = container.querySelector('input[type="file"]');
            if (fileInput) fileInput.required = true;
            if (type === 'tifoid') {
                const dateInput = document.getElementById('tarikh_suntikan');
                if (dateInput) dateInput.required = true;
            }
        } else {
            container.style.display = 'none';
            const fileInput = container.querySelector('input[type="file"]');
            if (fileInput) {
                fileInput.required = false;
                fileInput.value = '';
            }
            if (type === 'tifoid') {
                const dateInput = document.getElementById('tarikh_suntikan');
                if (dateInput) {
                    dateInput.required = false;
                    dateInput.value = '';
                }
            }
        }
    }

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

        // Kekalkan pilihan jika sah, atau semak initial value
        const initPetak = (window.__INITIAL_PILIHAN_PETAK__ === 'Berbakar' || window.__INITIAL_PILIHAN_PETAK__ === 'Petak Berbakar')
            ? 'Berbakar (1 Petak)'
            : window.__INITIAL_PILIHAN_PETAK__;
        if (currentPetakVal === '2 Petak' && has2Petak) {
            selPetak.value = '2 Petak';
        } else if (currentPetakVal === 'Berbakar (1 Petak)' || currentPetakVal === 'Berbakar') {
            selPetak.value = 'Berbakar (1 Petak)';
        } else if (currentPetakVal === '1 Petak') {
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

        // Hadkan pilihan Kategori Jualan mengikut Jenis Petak
        if (selKategori) {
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
        // Auto scroll & highlight lokasi jika dipilih daripada seksyen lokasi dashboard
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('lokasi_id')) {
            const selLokasi = document.getElementById('lokasi_id');
            if (selLokasi) {
                setTimeout(function() {
                    selLokasi.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    selLokasi.style.transition = 'all 0.3s ease';
                    selLokasi.style.borderColor = '#00897b';
                    selLokasi.style.boxShadow = '0 0 0 4px rgba(0, 137, 123, 0.25)';
                    setTimeout(function() {
                        selLokasi.style.boxShadow = '';
                    }, 3500);
                }, 300);
            }
        }

        const mykadFileInput = document.querySelector('input[name="no_kp_pdf"]');
        if (mykadFileInput) {
            mykadFileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const max5MB = 5 * 1024 * 1024;
                    if (this.files[0].size > max5MB) {
                        alert('Saiz Salinan MyKad tidak boleh melebihi 5MB.');
                        this.value = '';
                    }
                }
            });
        }

        const icInput = document.getElementById('no_kp');
        if (icInput) {
            const formatIcValue = (val) => {
                const digits = String(val || '').replace(/\D/g, '').slice(0, 12);
                if (digits.length > 8) {
                    return digits.slice(0, 6) + '-' + digits.slice(6, 8) + '-' + digits.slice(8);
                }
                if (digits.length > 6) {
                    return digits.slice(0, 6) + '-' + digits.slice(6);
                }
                return digits;
            };
            icInput.value = formatIcValue(icInput.value);

            // Auto-format kepada XXXXXX-XX-XXXX
            icInput.addEventListener('input', function() {
                this.value = formatIcValue(this.value);
            });

            // Auto-format kandungan semasa paste
            icInput.addEventListener('paste', function(e) {
                e.preventDefault();
                const text = (e.clipboardData || window.clipboardData).getData('text');
                this.value = formatIcValue(text);
            });
        }

        // Pengesahan sebelum hantar borang
        const form = document.querySelector('form');
        if (form && icInput) {
            form.addEventListener('submit', function(e) {
                const icVal = icInput.value.trim();
                if (!/^\d{6}-01-\d{4}$/.test(icVal)) {
                    e.preventDefault();
                    alert('Permohonan hanya dibenarkan untuk pemegang No. Kad Pengenalan kod negeri 01 mengikut format XXXXXX-01-XXXX. Sila kemaskini di Profil Saya.');
                    icInput.focus();
                    return false;
                }
            });
        }
        // Interaksi apabila pemohon cuba klik atau edit maklumat profil yang dikunci
        const lockedFields = document.querySelectorAll('.locked-profile-field');
        lockedFields.forEach(function(field) {
            field.addEventListener('click', function(e) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'Maklumat Dikunci',
                        html: 'Maklumat <b>Nama, No. Kad Pengenalan</b> dan <b>No. Telefon</b> diambil secara terus daripada profil akaun anda.<br><br>Sekiranya terdapat sebarang kesilapan atau maklumat belum lengkap, sila kemaskini di bahagian <b>Profil Saya</b>.',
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

        // Sekiranya profil belum lengkap, halang hantar borang dan arahkan ke profil
        <?php if ($isProfileIncomplete): ?>
        if (form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Profil Belum Lengkap!',
                        html: 'Sila lengkapkan maklumat <b>No. Kad Pengenalan (12 digit)</b>, <b>No. Telefon</b>, <b>Alamat Kediaman</b>, serta <b>Muat Naik Gambar Pemohon</b> di <b>Profil Saya</b> terlebih dahulu sebelum membuat permohonan.',
                        confirmButtonText: '<i class="bi bi-person-gear"></i> Lengkapkan Profil & Gambar',
                        confirmButtonColor: '#f59e0b',
                        showCancelButton: true,
                        cancelButtonText: 'Batal'
                    }).then((res) => {
                        if (res.isConfirmed) {
                            window.location.href = 'profil.php';
                        }
                    });
                } else {
                    alert('Profil anda belum lengkap. Sila muat naik Gambar Pemohon dan lengkapkan profil di Profil Saya terlebih dahulu.');
                    window.location.href = 'profil.php';
                }
                return false;
            });
        }
        <?php endif; ?>
    });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <?php include 'footer.php'; ?>