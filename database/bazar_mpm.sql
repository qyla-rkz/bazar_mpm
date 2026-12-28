-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 07:35 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bazar_mpm`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_log`
--

CREATE TABLE `audit_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_identifier` varchar(150) DEFAULT NULL,
  `user_nama` varchar(150) DEFAULT NULL,
  `peranan` varchar(50) DEFAULT NULL,
  `tindakan` varchar(120) NOT NULL,
  `sasaran_id` varchar(100) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `alamat_ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `jabatan`
--

CREATE TABLE `jabatan` (
  `id_jabatan` int(11) NOT NULL,
  `nama_jabatan` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `jabatan`
--

INSERT INTO `jabatan` (`id_jabatan`, `nama_jabatan`) VALUES
(1, 'Jabatan Khidmat Pengurusan'),
(2, 'Jabatan Komunikasi Korporat dan Kemasyarakatan'),
(3, 'Jabatan Kewangan'),
(4, 'Jabatan Kejuruteraan'),
(5, 'Jabatan Penilaian dan Pengurusan Harta'),
(6, 'Jabatan Bangunan'),
(7, 'Jabatan Kesihatan dan Pelesenan'),
(8, 'Jabatan Penguatkuasaan'),
(9, 'Jabatan Perancangan Pembangunan dan Landskap'),
(10, 'Unit Teknologi Maklumat (ICT)'),
(11, 'Unit Perolehan dan Pengurusan Kontrak'),
(12, 'Unit Undang-undang'),
(13, 'Unit Audit Dalam'),
(14, 'Unit Pusat Setempat (OSC)'),
(15, 'Unit Pesuruhjaya Bangunan (COB)'),
(16, 'Jabatan Perlesenan dan Penguatkuasaan');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `identifier` varchar(191) NOT NULL DEFAULT '',
  `portal` varchar(30) NOT NULL DEFAULT 'admin',
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lokasi_bazar`
--

CREATE TABLE `lokasi_bazar` (
  `id` int(11) NOT NULL,
  `nama_lokasi` varchar(255) NOT NULL,
  `bil_petak_mpm` int(11) NOT NULL DEFAULT 0,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lokasi_bazar`
--

INSERT INTO `lokasi_bazar` (`id`, `nama_lokasi`, `bil_petak_mpm`, `aktif`, `created_at`) VALUES
(1, 'Dewan Jubli Intan Muar', 168, 1, '2026-09-30 08:35:49'),
(3, 'Pusat Perniagaan Kampung Tengah', 131, 1, '2026-09-30 08:35:49'),
(4, 'Pekan Baru Parit Yusof', 63, 1, '2026-09-30 08:35:49'),
(5, 'Pekan Pagoh', 40, 1, '2026-09-30 08:35:49'),
(6, 'Tapak Pasar Tani Pagoh Jaya', 112, 1, '2026-09-30 08:35:49'),
(8, 'Tempat Letak Kereta Pasar Awam Parit Jawa', 24, 1, '2026-09-30 08:35:49'),
(9, 'Taman Tun Sulaiman Ninam Shah', 24, 1, '2026-09-30 08:35:49'),
(10, 'Kampung Kenangan Tun Dr Ismail (II)', 20, 1, '2026-09-30 08:35:49'),
(11, 'Taman Bakri Mulia', 22, 1, '2026-09-30 08:35:49'),
(12, 'Dataran Bukit Pasir', 23, 1, '2026-09-30 08:35:49'),
(13, 'Taman Gemilang', 38, 1, '2026-09-30 08:35:49');

-- --------------------------------------------------------

--
-- Table structure for table `maklumat`
--

CREATE TABLE `maklumat` (
  `id` int(11) NOT NULL,
  `tajuk` varchar(255) NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `tarikh_mula` date NOT NULL,
  `masa_mula` time NOT NULL,
  `tarikh_tutup` date NOT NULL,
  `masa_tutup` time NOT NULL,
  `keterangan` text DEFAULT NULL,
  `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `tarikh_dicipta` datetime NOT NULL DEFAULT current_timestamp(),
  `tarikh_dikemaskini` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `password_otp`
--

CREATE TABLE `password_otp` (
  `id_otp` int(11) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `otp` varchar(6) NOT NULL,
  `expired_at` datetime NOT NULL,
  `status` enum('Pending','Expired','Used') NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `role` varchar(50) DEFAULT 'peniaga',
  `used` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pengguna`
--

CREATE TABLE `pengguna` (
  `id_pengguna` int(11) NOT NULL,
  `id_staf` varchar(50) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `jawatan` varchar(255) DEFAULT NULL,
  `emel` varchar(255) NOT NULL,
  `kata_laluan` varchar(255) DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `id_jabatan` int(11) DEFAULT NULL,
  `peranan` enum('Staf','Ketua Jabatan','Super Admin') NOT NULL DEFAULT 'Staf',
  `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `tarikh_dicipta` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pengguna`
--

INSERT INTO `pengguna` (`id_pengguna`, `id_staf`, `nama`, `jawatan`, `emel`, `kata_laluan`, `gambar`, `id_jabatan`, `peranan`, `status`, `tarikh_dicipta`) VALUES
(1, 'superadmin', 'Super Admin ICT', 'Kerani Unit Teknologi Maklumat', 'ict@mpm.gov.my', '$2y$10$ndI0mU4EIWEf1IWgmG42QuEL6xNBpYAvmeAD8Fb5UnvXkafSPjcQe', NULL, 10, 'Super Admin', 'Aktif', '2026-11-16 02:22:00');

-- --------------------------------------------------------

--
-- Table structure for table `peniaga`
--

CREATE TABLE `peniaga` (
  `id_peniaga` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `no_kp` varchar(20) DEFAULT NULL,
  `no_tel` varchar(30) NOT NULL,
  `email` varchar(255) NOT NULL,
  `alamat` text DEFAULT NULL,
  `poskod` varchar(10) DEFAULT NULL,
  `gambar_pemohon` varchar(255) DEFAULT NULL,
  `mohon_padam` tinyint(1) DEFAULT 0,
  `tarikh_mohon_padam` datetime DEFAULT NULL,
  `sebab_padam` text DEFAULT NULL,
  `status_akaun` varchar(30) DEFAULT 'Aktif',
  `tarikh_dicipta` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `permohonan_bazar`
--

CREATE TABLE `permohonan_bazar` (
  `id` int(11) NOT NULL,
  `no_rujukan` varchar(30) DEFAULT NULL,
  `gmail` varchar(255) NOT NULL,
  `username` varchar(100) NOT NULL,
  `ssm_pdf` varchar(255) DEFAULT NULL,
  `buku_suntikan_tifoid_pdf` varchar(255) DEFAULT NULL,
  `sijil_pengendali_makanan_pdf` varchar(255) DEFAULT NULL,
  `nama_penuh` varchar(255) NOT NULL,
  `no_kp` varchar(20) DEFAULT NULL,
  `no_kp_pdf` varchar(255) DEFAULT NULL,
  `gambar_pemohon` varchar(255) DEFAULT NULL,
  `alamat` text NOT NULL,
  `no_telefon` varchar(30) NOT NULL,
  `tifoid_status` enum('Ada','Tiada') NOT NULL,
  `tarikh_suntikan` date DEFAULT NULL,
  `sijil_pengendali_makanan_status` enum('Ada','Tiada') NOT NULL,
  `ssm_muar_status` enum('Ada','Tiada') NOT NULL,
  `lokasi_bazar` varchar(255) NOT NULL,
  `pilihan_petak` varchar(50) NOT NULL DEFAULT '1 Petak',
  `kategori_jualan` varchar(100) NOT NULL,
  `jenis_kategori_jualan` text NOT NULL,
  `pengakuan` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('Menunggu Semakan','Disemak','Perlu Kemaskini','Diluluskan','Ditolak') NOT NULL DEFAULT 'Menunggu Semakan',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `tarikh_kemaskini` datetime DEFAULT NULL,
  `tarikh_semakan` datetime DEFAULT NULL,
  `disemak_oleh` varchar(100) DEFAULT NULL,
  `diluluskan_oleh` varchar(100) DEFAULT NULL,
  `tarikh_diluluskan` datetime DEFAULT NULL,
  `catatan_kemaskini` text DEFAULT NULL,
  `email_content` text DEFAULT NULL,
  `sebab_ditolak` text DEFAULT NULL,
  `lokasi_id` int(11) NOT NULL,
  `tahun_bazar` year(4) DEFAULT NULL,
  `mohon_buka_kemaskini` tinyint(1) DEFAULT 0,
  `status_buka_kemaskini` varchar(50) DEFAULT 'Tiada',
  `sebab_mohon_kemaskini` text DEFAULT NULL,
  `staf_mohon_kemaskini` varchar(100) DEFAULT NULL,
  `tarikh_mohon_kemaskini` datetime DEFAULT NULL,
  `diluluskan_oleh_superadmin` varchar(100) DEFAULT NULL,
  `tarikh_lulus_kemaskini` datetime DEFAULT NULL,
  `tarikh_tamat_kemaskini` datetime DEFAULT NULL,
  `catatan_superadmin` text DEFAULT NULL,
  `maklumat_dikunci` text DEFAULT NULL,
  `emel_pengundian_dihantar` tinyint(1) DEFAULT 0,
  `no_undi` varchar(50) DEFAULT NULL,
  `tarikh_no_undi` datetime DEFAULT NULL,
  `no_resit_pelbagai` varchar(100) DEFAULT NULL,
  `status_kehadiran_undi` varchar(30) NOT NULL DEFAULT 'Belum Disahkan',
  `status_gantian` varchar(30) NOT NULL DEFAULT 'Tiada',
  `tarikh_dipilih_gantian` datetime DEFAULT NULL,
  `status_jual_semula` varchar(40) NOT NULL DEFAULT 'Tersedia',
  `pembeli_jual_semula` varchar(255) DEFAULT NULL,
  `pembeli_permohonan_id` int(11) DEFAULT NULL,
  `no_resit_jual_semula` varchar(100) DEFAULT NULL,
  `tarikh_jual_semula` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `petak_tahunan`
--

CREATE TABLE `petak_tahunan` (
  `id` int(10) UNSIGNED NOT NULL,
  `lokasi_id` int(11) NOT NULL,
  `tahun` year(4) NOT NULL,
  `jumlah_petak` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `kuota_1petak` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `kuota_2petak` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `kuota_berbakar` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `petak_tahunan`
--

INSERT INTO `petak_tahunan` (`id`, `lokasi_id`, `tahun`, `jumlah_petak`, `kuota_1petak`, `kuota_2petak`, `kuota_berbakar`, `created_at`, `updated_at`) VALUES
(36, 12, '2026', 23, 20, 0, 3, '2026-10-05 01:33:23', '2026-10-05 01:36:26'),
(38, 1, '2026', 168, 65, 45, 13, '2026-10-05 01:33:33', '2026-10-05 01:33:33'),
(39, 10, '2026', 20, 16, 0, 4, '2026-10-05 01:33:44', '2026-10-05 01:33:44'),
(41, 6, '2026', 112, 48, 25, 14, '2026-10-05 01:34:06', '2026-10-05 01:34:06'),
(42, 8, '2026', 24, 20, 0, 4, '2026-10-05 01:34:17', '2026-10-05 01:34:17'),
(43, 5, '2026', 40, 35, 0, 5, '2026-10-05 01:34:27', '2026-10-05 01:34:27'),
(44, 4, '2026', 63, 53, 0, 10, '2026-10-05 01:34:35', '2026-10-05 01:34:35'),
(45, 3, '2026', 131, 116, 0, 15, '2026-10-05 01:34:43', '2026-10-05 01:34:43'),
(46, 11, '2026', 22, 18, 0, 4, '2026-10-05 01:34:56', '2026-10-05 01:34:56'),
(47, 13, '2026', 38, 31, 0, 7, '2026-10-05 01:35:05', '2026-10-05 01:35:05'),
(48, 9, '2026', 24, 20, 0, 4, '2026-10-05 01:35:14', '2026-10-05 01:35:14'),
(51, 12, '2027', 23, 20, 0, 3, '2026-10-05 02:34:20', '2026-12-12 07:39:08'),
(53, 1, '2027', 168, 65, 45, 13, '2026-10-05 02:34:20', '2026-12-04 03:50:39'),
(54, 10, '2027', 20, 16, 0, 4, '2026-10-05 02:34:20', '2026-12-04 03:51:02'),
(56, 6, '2027', 112, 48, 25, 14, '2026-10-05 02:34:20', '2026-12-04 03:53:52'),
(57, 8, '2027', 24, 20, 0, 4, '2026-10-05 02:34:20', '2026-12-04 03:54:08'),
(58, 5, '2027', 40, 35, 0, 5, '2026-10-05 02:34:20', '2026-12-04 03:51:49'),
(59, 4, '2027', 63, 53, 0, 10, '2026-10-05 02:34:20', '2026-12-04 03:51:34'),
(60, 3, '2027', 131, 116, 0, 15, '2026-10-05 02:34:20', '2026-12-04 03:52:11'),
(61, 11, '2027', 22, 18, 0, 4, '2026-10-05 02:34:20', '2026-12-04 03:52:34'),
(62, 13, '2027', 38, 31, 0, 7, '2026-10-05 02:34:20', '2026-12-04 03:52:54'),
(63, 9, '2027', 24, 20, 0, 4, '2026-10-05 02:34:20', '2026-12-04 03:53:13'),
(68, 1, '2028', 168, 65, 45, 13, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(70, 3, '2028', 131, 116, 0, 15, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(71, 4, '2028', 63, 53, 0, 10, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(72, 5, '2028', 40, 35, 0, 5, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(73, 6, '2028', 112, 48, 25, 14, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(75, 8, '2028', 24, 20, 0, 4, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(76, 9, '2028', 24, 20, 0, 4, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(77, 10, '2028', 20, 16, 0, 4, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(78, 11, '2028', 22, 18, 0, 4, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(79, 12, '2028', 23, 20, 0, 3, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(80, 13, '2028', 38, 31, 0, 7, '2026-10-05 02:58:30', '2026-10-05 02:58:30');

-- --------------------------------------------------------

--
-- Table structure for table `rekod_padam_peniaga`
--

CREATE TABLE `rekod_padam_peniaga` (
  `id` int(11) NOT NULL,
  `id_peniaga` int(11) DEFAULT NULL,
  `username` varchar(100) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `no_kp` varchar(20) DEFAULT NULL,
  `no_tel` varchar(30) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `poskod` varchar(10) DEFAULT NULL,
  `sebab_padam` text DEFAULT NULL,
  `status_permohonan` enum('Menunggu Tindakan','Diluluskan & Dipadam','Ditolak','Dibatalkan Peniaga','Dipadam Terus') NOT NULL DEFAULT 'Menunggu Tindakan',
  `padam_permohonan_sekali` tinyint(1) NOT NULL DEFAULT 0,
  `tarikh_mohon` datetime NOT NULL DEFAULT current_timestamp(),
  `tarikh_tindakan` datetime DEFAULT NULL,
  `diproses_oleh` varchar(150) DEFAULT NULL,
  `catatan_tindakan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('maintenance_mode', '0', '2026-12-04 03:35:42');

-- --------------------------------------------------------

--
-- Table structure for table `tetapan_pengundian`
--

CREATE TABLE `tetapan_pengundian` (
  `id` int(11) NOT NULL,
  `tahun` year(4) NOT NULL,
  `lokasi_bazar` varchar(255) NOT NULL DEFAULT 'Semua Lokasi',
  `tarikh_undi` date NOT NULL,
  `masa_mula` time NOT NULL DEFAULT '09:00:00',
  `masa_tamat` time DEFAULT '13:00:00',
  `tempat_undi` varchar(255) NOT NULL,
  `catatan` text DEFAULT NULL,
  `jumlah_emel_dihantar` int(11) NOT NULL DEFAULT 0,
  `ditetapkan_oleh` varchar(100) DEFAULT NULL,
  `tarikh_ditetapkan` datetime NOT NULL DEFAULT current_timestamp(),
  `tarikh_kemaskini` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tetapan_permohonan`
--

CREATE TABLE `tetapan_permohonan` (
  `id` int(11) NOT NULL,
  `tahun` year(4) NOT NULL,
  `tarikh_mula` date NOT NULL,
  `masa_mula` time NOT NULL DEFAULT '08:00:00',
  `tarikh_tutup` date NOT NULL,
  `masa_tutup` time NOT NULL DEFAULT '17:00:00',
  `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `catatan` varchar(255) DEFAULT NULL,
  `tarikh_dikemaskini` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tindakan` (`tindakan`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `jabatan`
--
ALTER TABLE `jabatan`
  ADD PRIMARY KEY (`id_jabatan`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ip_portal_time` (`ip_address`,`portal`,`attempted_at`),
  ADD KEY `idx_id_portal_time` (`identifier`,`portal`,`attempted_at`);

--
-- Indexes for table `lokasi_bazar`
--
ALTER TABLE `lokasi_bazar`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `maklumat`
--
ALTER TABLE `maklumat`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `password_otp`
--
ALTER TABLE `password_otp`
  ADD PRIMARY KEY (`id_otp`),
  ADD KEY `idx_id_pengguna` (`id_pengguna`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `email` (`email`),
  ADD KEY `token` (`token`);

--
-- Indexes for table `pengguna`
--
ALTER TABLE `pengguna`
  ADD PRIMARY KEY (`id_pengguna`),
  ADD UNIQUE KEY `id_staf` (`id_staf`),
  ADD UNIQUE KEY `emel` (`emel`),
  ADD KEY `fk_pengguna_jabatan` (`id_jabatan`);

--
-- Indexes for table `peniaga`
--
ALTER TABLE `peniaga`
  ADD PRIMARY KEY (`id_peniaga`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `permohonan_bazar`
--
ALTER TABLE `permohonan_bazar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_permohonan_lokasi` (`lokasi_id`);

--
-- Indexes for table `petak_tahunan`
--
ALTER TABLE `petak_tahunan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_lokasi_tahun` (`lokasi_id`,`tahun`),
  ADD KEY `idx_tahun` (`tahun`);

--
-- Indexes for table `rekod_padam_peniaga`
--
ALTER TABLE `rekod_padam_peniaga`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_id_peniaga` (`id_peniaga`),
  ADD KEY `idx_status_permohonan` (`status_permohonan`),
  ADD KEY `idx_tarikh_mohon` (`tarikh_mohon`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `tetapan_pengundian`
--
ALTER TABLE `tetapan_pengundian`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tahun` (`tahun`),
  ADD KEY `lokasi_bazar` (`lokasi_bazar`);

--
-- Indexes for table `tetapan_permohonan`
--
ALTER TABLE `tetapan_permohonan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `tahun` (`tahun`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `jabatan`
--
ALTER TABLE `jabatan`
  MODIFY `id_jabatan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `lokasi_bazar`
--
ALTER TABLE `lokasi_bazar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `maklumat`
--
ALTER TABLE `maklumat`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_otp`
--
ALTER TABLE `password_otp`
  MODIFY `id_otp` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengguna`
--
ALTER TABLE `pengguna`
  MODIFY `id_pengguna` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `peniaga`
--
ALTER TABLE `peniaga`
  MODIFY `id_peniaga` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `permohonan_bazar`
--
ALTER TABLE `permohonan_bazar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `petak_tahunan`
--
ALTER TABLE `petak_tahunan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=93;

--
-- AUTO_INCREMENT for table `rekod_padam_peniaga`
--
ALTER TABLE `rekod_padam_peniaga`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tetapan_pengundian`
--
ALTER TABLE `tetapan_pengundian`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tetapan_permohonan`
--
ALTER TABLE `tetapan_permohonan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `password_otp`
--
ALTER TABLE `password_otp`
  ADD CONSTRAINT `fk_password_otp_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pengguna`
--
ALTER TABLE `pengguna`
  ADD CONSTRAINT `fk_pengguna_jabatan` FOREIGN KEY (`id_jabatan`) REFERENCES `jabatan` (`id_jabatan`) ON UPDATE CASCADE;

--
-- Constraints for table `permohonan_bazar`
--
ALTER TABLE `permohonan_bazar`
  ADD CONSTRAINT `fk_permohonan_lokasi` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi_bazar` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
