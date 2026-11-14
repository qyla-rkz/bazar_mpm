<?php
// api/departments_helper.php
// Helper untuk memastikan jadual departments wujud dan diisi dengan data awal

function ensureDepartmentsTable($pdo) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `departments` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(150) NOT NULL UNIQUE,
            `code` varchar(50) DEFAULT NULL,
            `status` enum('active','inactive') DEFAULT 'active',
            `description` text DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");

        // Semak jika jadual masih kosong
        $count = (int)$pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
        if ($count === 0) {
            $defaultDepartments = [
                ['name' => 'Jabatan Bangunan', 'code' => 'JB', 'desc' => 'Pengurusan bangunan dan kawalan struktur bangunan.'],
                ['name' => 'Jabatan Kejuruteraan', 'code' => 'JK', 'desc' => 'Penyelenggaraan infrastruktur awam, jalan raya, dan saliran.'],
                ['name' => 'Jabatan Kesihatan dan Pelesenan', 'code' => 'JKP', 'desc' => 'Kebersihan awam, kawalan vektor, dan urusan pelesenan perniagaan.'],
                ['name' => 'Jabatan Kewangan', 'code' => 'JKW', 'desc' => 'Pengurusan perakaunan, belanjawan, dan perolehan kewangan.'],
                ['name' => 'Jabatan Khidmat Pengurusan', 'code' => 'JKP', 'desc' => 'Pentadbiran sumber manusia, kebajikan staf, dan latihan.'],
                ['name' => 'Jabatan Komunikasi Koprat dan Kemasyarakatan', 'code' => 'JKKK', 'desc' => 'Perhubungan awam, aduan, dan program kemasyarakatan.'],
                ['name' => 'Jabatan Penguatkuasaan', 'code' => 'JP', 'desc' => 'Penguatkuasaan undang-undang kecil dan undang-undang MPM.'],
                ['name' => 'Jabatan Penilaian dan Pengurusan Harta', 'code' => 'JPPH', 'desc' => 'Penilaian cukai taksiran dan pengurusan aset harta majlis.'],
                ['name' => 'Jabatan Perancangan dan Pembangunan Landskap', 'code' => 'JPPL', 'desc' => 'Penyeliaan pelan landskap dan pengindahan taman bandar.'],
                ['name' => 'Kaunter Hasil', 'code' => 'KH', 'desc' => 'Pusat kutipan hasil dan bayaran awam.'],
                ['name' => 'Pejabat Setiausaha', 'code' => 'PSU', 'desc' => 'Pejabat Pentadbiran Setiausaha Majlis.'],
                ['name' => 'Pejabat YDP', 'code' => 'PYDP', 'desc' => 'Pejabat Yang Dipertua Majlis Perbandaran Muar.'],
                ['name' => 'Unit Audit Dalaman', 'code' => 'UAD', 'desc' => 'Audit pematuhan, kewangan, dan operasi majlis.'],
                ['name' => 'Unit Perolehan dan Pengurusan Kontrak', 'code' => 'UPPK', 'desc' => 'Penyeliaan tender, sebut harga, dan kontrak rasmi.'],
                ['name' => 'Unit Persuruhjaya Bangunan', 'code' => 'COB', 'desc' => 'Pengurusan strata dan pesuruhjaya bangunan.'],
                ['name' => 'Unit Pusat Setempat', 'code' => 'OSC', 'desc' => 'Pusat Setempat kelulusan pelan pemajuan.'],
                ['name' => 'Unit Teknologi Maklumat', 'code' => 'UTM', 'desc' => 'Pengurusan sistem ICT, rangkaian, perkakasan, dan keselamatan data.'],
                ['name' => 'Unit Undang-Undang', 'code' => 'UUU', 'desc' => 'Nasihat perundangan majlis dan pendakwaan mahkamah.']
            ];

            $insertStmt = $pdo->prepare("INSERT IGNORE INTO departments (name, code, status, description) VALUES (?, ?, 'active', ?)");
            foreach ($defaultDepartments as $dept) {
                $insertStmt->execute([$dept['name'], $dept['code'], $dept['desc']]);
            }

            // Masukkan juga jabatan sedia ada dalam jadual users jika belum ada
            try {
                $userDepts = $pdo->query("SELECT DISTINCT department FROM users WHERE department IS NOT NULL AND department != '' AND department != '-'")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($userDepts as $uDept) {
                    $uDept = trim($uDept);
                    if (!empty($uDept)) {
                        $insertStmt->execute([$uDept, null, 'Jabatan dikesan daripada rekod pengguna sedia ada.']);
                    }
                }
            } catch (Exception $e) {
                // Abaikan jika query users gagal
            }
        }
    } catch (Exception $e) {
        error_log("ensureDepartmentsTable error: " . $e->getMessage());
    }
}

