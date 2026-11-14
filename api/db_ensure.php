<?php
// api/db_ensure.php
// Pemeriksaan dan penyelarasan struktur pangkalan data secara automatik

function ensureDatabaseSchema($pdo) {
    static $executed = false;
    if ($executed) return;
    $executed = true;

    // Cache semakan skema selama 1 jam bagi mengelakkan query DDL berulang pada setiap request
    $flagFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eict_db_ensured.flag';
    if (file_exists($flagFile) && (time() - filemtime($flagFile)) < 3600) {
        return;
    }

    try {
        // 1. Jadual staff_assets: Pastikan kolum penting wujud
        $staffAssetCols = [
            'status' => "ALTER TABLE `staff_assets` ADD COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'Aktif'",
            'no_siri_pendaftaran' => "ALTER TABLE `staff_assets` ADD COLUMN `no_siri_pendaftaran` VARCHAR(100) DEFAULT NULL",
            'usage_type' => "ALTER TABLE `staff_assets` ADD COLUMN `usage_type` VARCHAR(50) DEFAULT 'Staff Use'",
            'maklumat_ict' => "ALTER TABLE `staff_assets` ADD COLUMN `maklumat_ict` TEXT DEFAULT NULL"
        ];
        foreach ($staffAssetCols as $col => $sql) {
            try {
                $chk = $pdo->query("SHOW COLUMNS FROM `staff_assets` LIKE '$col'")->fetch();
                if (!$chk) {
                    $pdo->exec($sql);
                }
            } catch (Exception $e) {}
        }

        // 2. Jadual reports: Pastikan kolum penting wujud
        $reportCols = [
            'proses_semasa' => "ALTER TABLE `reports` ADD COLUMN `proses_semasa` VARCHAR(100) DEFAULT NULL",
            'asset_id' => "ALTER TABLE `reports` ADD COLUMN `asset_id` INT(11) DEFAULT NULL",
            'lampiran_spec' => "ALTER TABLE `reports` ADD COLUMN `lampiran_spec` LONGTEXT DEFAULT NULL",
            'keputusan_jawatan' => "ALTER TABLE `reports` ADD COLUMN `keputusan_jawatan` VARCHAR(255) DEFAULT 'Ketua Jabatan ICT'",
            'updated_at' => "ALTER TABLE `reports` ADD COLUMN `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
            'staff_verified' => "ALTER TABLE `reports` ADD COLUMN `staff_verified` TINYINT(1) DEFAULT 0"
        ];
        foreach ($reportCols as $col => $sql) {
            try {
                $chk = $pdo->query("SHOW COLUMNS FROM `reports` LIKE '$col'")->fetch();
                if (!$chk) {
                    $pdo->exec($sql);
                }
            } catch (Exception $e) {}
        }

        // Kemaskini lalai keputusan_jawatan yang masih kosong atau NULL kepada 'Ketua Jabatan ICT'
        try {
            $pdo->exec("UPDATE `reports` SET `keputusan_jawatan` = 'Ketua Jabatan ICT' WHERE (`keputusan_jawatan` IS NULL OR TRIM(`keputusan_jawatan`) = '') AND `keputusan` IS NOT NULL AND `keputusan` != 'Pending'");
        } catch (Exception $e) {}

        // 3. Jadual disposed_assets: Pastikan wujud dan mempunyai kolum yang betul
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `disposed_assets` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `asset_id` int(11) DEFAULT NULL,
                `report_id` int(11) DEFAULT NULL,
                `no_siri_pendaftaran` varchar(255) DEFAULT NULL,
                `serial_number` varchar(255) DEFAULT NULL,
                `asset_type` varchar(100) DEFAULT NULL,
                `model_komputer` varchar(255) DEFAULT NULL,
                `nama_pegawai` varchar(255) DEFAULT NULL,
                `jawatan` varchar(255) DEFAULT NULL,
                `jabatan_unit` varchar(255) DEFAULT NULL,
                `tarikh_perolehan` date DEFAULT NULL,
                `harga_perolehan_asal` decimal(10,2) DEFAULT 0.00,
                `tarikh_lupus` date DEFAULT NULL,
                `kaedah_pelupusan` varchar(100) DEFAULT NULL,
                `sebab_lupus` text DEFAULT NULL,
                `no_rujukan_kelulusan` varchar(100) DEFAULT NULL,
                `pegawai_pelulus` varchar(255) DEFAULT NULL,
                `catatan` text DEFAULT NULL,
                `status` varchar(50) DEFAULT 'Dilupuskan',
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (Exception $e) {}

        // 4. Jadual departments: Pastikan wujud dan semua status aktif
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `departments` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL,
                `code` varchar(50) DEFAULT NULL,
                `status` enum('active','inactive') DEFAULT 'active',
                `description` text DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

            // Pastikan semua jabatan berada dalam status aktif (tiada konsep jabatan dibubarkan)
            $pdo->exec("UPDATE `departments` SET `status` = 'active' WHERE `status` = 'inactive'");
        } catch (Exception $e) {}

        // 5. Jadual activity_logs: Pastikan wujud
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `activity_logs` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `activity_type` varchar(100) NOT NULL,
                `description` text NOT NULL,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (Exception $e) {}

        // 6. Jadual password_resets: Pastikan wujud
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `email` varchar(255) NOT NULL,
                `token` varchar(255) NOT NULL,
                `used` tinyint(1) NOT NULL DEFAULT 0,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                `expires_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `email` (`email`),
                KEY `token` (`token`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (Exception $e) {}

        // 7. Jadual department_inventory: Pastikan wujud
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `department_inventory` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `department_name` varchar(255) NOT NULL,
                `assets_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
                `pc_count` int(11) DEFAULT 0,
                `printer_count` int(11) DEFAULT 0,
                `monitor_count` int(11) DEFAULT 0,
                `wifi_count` int(11) DEFAULT 0,
                `laptop_count` int(11) DEFAULT 0,
                `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `department_name` (`department_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (Exception $e) {}

        // 8. Pembersihan / Buang Struktur & Rekod yang Tidak Diperlukan
        // Buang VIEW 'assets' yang redundant jika wujud (aplikasi menggunakan staff_assets secara terus)
        try {
            $pdo->exec("DROP VIEW IF EXISTS `assets`");
        } catch (Exception $e) {}

        // Buang rekod aduan ujian kosong yang tidak sah (cth: perihal kosong & nombor siri kosong)
        try {
            $pdo->exec("DELETE FROM `reports` WHERE (nombor_siri IS NULL OR TRIM(nombor_siri) = '') AND (perihal_kerosakan IS NULL OR TRIM(perihal_kerosakan) = '') AND status = 'Pending'");
        } catch (Exception $e) {}

        // Rekod bahawa skema telah disahkan
        @touch($flagFile);

    } catch (Exception $globalEx) {
        // Fail silently supaya tidak mengganggu aliran aplikasi
    }
}

