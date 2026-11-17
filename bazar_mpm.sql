-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Oct 13, 2026 at 01:15 AM
-- Server version: 8.4.3
-- PHP Version: 8.3.26

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `password_otp`;
DROP TABLE IF EXISTS `permohonan_bazar`;
DROP TABLE IF EXISTS `petak_tahunan`;
DROP TABLE IF EXISTS `pengguna`;
DROP TABLE IF EXISTS `peniaga`;
DROP TABLE IF EXISTS `lokasi_bazar`;
DROP TABLE IF EXISTS `maklumat`;
DROP TABLE IF EXISTS `jabatan`;
SET FOREIGN_KEY_CHECKS = 1;



/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `bazar ramadan`
--

-- --------------------------------------------------------

--
-- Table structure for table `jabatan`
--

CREATE TABLE `jabatan` (
  `id_jabatan` int NOT NULL,
  `nama_jabatan` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
(15, 'Unit Pesuruhjaya Bangunan (COB)');

-- --------------------------------------------------------

--
-- Table structure for table `lokasi_bazar`
--

CREATE TABLE `lokasi_bazar` (
  `id` int NOT NULL,
  `nama_lokasi` varchar(255) NOT NULL,
  `bil_petak_mpm` int NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `lokasi_bazar`
--

INSERT INTO `lokasi_bazar` (`id`, `nama_lokasi`, `bil_petak_mpm`, `aktif`, `created_at`) VALUES
(1, 'Dewan Jubli Intan (untuk 1 petak)', 23, 1, '2026-09-30 08:35:49'),
(2, 'Dewan Jubli Intan (* untuk 2 petak)', 122, 1, '2026-09-30 08:35:49'),
(3, 'Pusat Perniagaan Kampung Tengah', 131, 1, '2026-09-30 08:35:49'),
(4, 'Pekan Parit Yusof', 63, 1, '2026-09-30 08:35:49'),
(5, 'Pekan Pagoh', 40, 1, '2026-09-30 08:35:49'),
(6, 'Pagoh Jaya (untuk 1 petak)', 84, 1, '2026-09-30 08:35:49'),
(7, 'Pagoh Jaya (* untuk 2 petak)', 14, 1, '2026-09-30 08:35:49'),
(8, 'Parit Jawa', 24, 1, '2026-09-30 08:35:49'),
(9, 'Taman Tun Sulaiman Ninam Shah', 24, 1, '2026-09-30 08:35:49'),
(10, 'Kampung Kenangan', 20, 1, '2026-09-30 08:35:49'),
(11, 'Taman Bakri Mulia', 22, 1, '2026-09-30 08:35:49'),
(12, 'Dataran Bukit Pasir', 23, 1, '2026-09-30 08:35:49'),
(13, 'Taman Gemilang', 38, 1, '2026-09-30 08:35:49');

-- --------------------------------------------------------

--
-- Table structure for table `maklumat`
--

CREATE TABLE `maklumat` (
  `id` int NOT NULL,
  `tajuk` varchar(255) NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `tarikh_mula` date NOT NULL,
  `masa_mula` time NOT NULL,
  `tarikh_tutup` date NOT NULL,
  `masa_tutup` time NOT NULL,
  `keterangan` text,
  `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `tarikh_dicipta` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tarikh_dikemaskini` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `maklumat`
--

INSERT INTO `maklumat` (`id`, `tajuk`, `gambar`, `tarikh_mula`, `masa_mula`, `tarikh_tutup`, `masa_tutup`, `keterangan`, `status`, `tarikh_dicipta`, `tarikh_dikemaskini`) VALUES
(4, 'Permohonan Bazar Ramadan 2027', 'maklumat_20261001075234_9ec66ca4.jpg', '2026-10-01', '08:00:00', '2026-10-28', '17:00:00', 'Permohonan Bazar Ramadan bagi tahun 2027 kini dibuka. Orang awam yang berminat untuk menyertai jualan Bazar Ramadan adalah dipelawa untuk mengemukakan permohonan secara dalam talian.\r\n\r\nSila pastikan semua maklumat yang diperlukan diisi dengan lengkap dan dokumen sokongan yang berkaitan dimuat naik sebelum permohonan dihantar.\r\n\r\nPermohonan yang lengkap akan disemak oleh pihak Majlis Perbandaran Muar. Keputusan permohonan akan dimaklumkan melalui e-mel yang didaftarkan.', 'Aktif', '2026-10-01 15:52:34', '2026-10-02 09:24:16');

-- --------------------------------------------------------

--
-- Table structure for table `password_otp`
--

CREATE TABLE `password_otp` (
  `id_otp` int NOT NULL,
  `id_pengguna` int NOT NULL,
  `otp` varchar(6) NOT NULL,
  `expired_at` datetime NOT NULL,
  `status` enum('Pending','Expired','Used') NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `password_otp`
--

INSERT INTO `password_otp` (`id_otp`, `id_pengguna`, `otp`, `expired_at`, `status`) VALUES
(12, 1, '754396', '2026-10-02 15:24:19', 'Used');

-- --------------------------------------------------------

--
-- Table structure for table `pengguna` (Super Admin & Admin)
--

CREATE TABLE `pengguna` (
  `id_pengguna` int NOT NULL,
  `id_staf` varchar(50) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `jawatan` varchar(255) DEFAULT NULL,
  `emel` varchar(255) NOT NULL,
  `kata_laluan` varchar(255) DEFAULT NULL,
  `id_jabatan` int DEFAULT NULL,
  `peranan` enum('Admin','Super Admin') NOT NULL DEFAULT 'Admin',
  `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `tarikh_dicipta` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `pengguna`
--

INSERT INTO `pengguna` (`id_pengguna`, `id_staf`, `nama`, `jawatan`, `emel`, `kata_laluan`, `id_jabatan`, `peranan`, `status`, `tarikh_dicipta`) VALUES
(1, 'superadmin', 'Super Admin ICT', 'Pegawai Teknologi Maklumat', 'ict@mpm.gov.my', '$2y$10$Pfju1msdPNOBYrd48GUCquMN5xCP6IUZ7Z3mqgQb85HNGzxPbgDSO', 10, 'Super Admin', 'Aktif', '2026-11-16 02:22:00'),
(2, '40016', 'Nurul Aqilah Khairuni', 'Penolong Pegawai Pelesenan', '40016@mpm.gov.my', '$2y$10$wcBDdjan36NNeoAYT5sYpebOif.jgxHZtpHodZiOvQMmLXyKfT4Ai', 7, 'Admin', 'Aktif', '2026-11-16 02:22:00');

-- --------------------------------------------------------

--
-- Table structure for table `peniaga`
--

CREATE TABLE `peniaga` (
  `id_peniaga` int NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `no_kp` varchar(20) DEFAULT NULL,
  `no_tel` varchar(30) NOT NULL,
  `email` varchar(255) NOT NULL,
  `alamat` text DEFAULT NULL,
  `google_picture` varchar(500) DEFAULT NULL,
  `google_id` varchar(100) DEFAULT NULL,
  `mohon_padam` tinyint(1) DEFAULT '0',
  `tarikh_mohon_padam` datetime DEFAULT NULL,
  `sebab_padam` text DEFAULT NULL,
  `status_akaun` varchar(30) DEFAULT 'Aktif',
  `tarikh_dicipta` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `peniaga`
--

-- --------------------------------------------------------

--
-- Table structure for table `permohonan_bazar`
--

CREATE TABLE `permohonan_bazar` (
  `id` int NOT NULL,
  `gmail` varchar(255) NOT NULL,
  `username` varchar(100) NOT NULL,
  `ssm_pdf` varchar(255) DEFAULT NULL,
  `buku_suntikan_tifoid_pdf` varchar(255) DEFAULT NULL,
  `sijil_pengendali_makanan_pdf` varchar(255) DEFAULT NULL,
  `nama_penuh` varchar(255) NOT NULL,
  `no_kp` varchar(20) DEFAULT NULL,
  `no_kp_pdf` varchar(255) DEFAULT NULL,
  `alamat` text NOT NULL,
  `no_telefon` varchar(30) NOT NULL,
  `tifoid_status` enum('Ada','Tiada') NOT NULL,
  `tarikh_suntikan` date DEFAULT NULL,
  `sijil_pengendali_makanan_status` enum('Ada','Tiada') NOT NULL,
  `ssm_muar_status` enum('Ada','Tiada') NOT NULL,
  `lokasi_bazar` varchar(255) NOT NULL,
  `kategori_jualan` varchar(100) NOT NULL,
  `jenis_kategori_jualan` text NOT NULL,
  `pengakuan` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('Menunggu Semakan','Perlu Kemaskini','Kemaskini','Diluluskan','Ditolak') NOT NULL DEFAULT 'Menunggu Semakan',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `tarikh_kemaskini` datetime DEFAULT NULL,
  `tarikh_semakan` datetime DEFAULT NULL,
  `disemak_oleh` varchar(100) DEFAULT NULL,
  `catatan_kemaskini` text,
  `email_content` text,
  `sebab_ditolak` text,
  `lokasi_id` int NOT NULL,
  `petak_ditolak_deduct` tinyint(1) NOT NULL DEFAULT '0',
  `tahun_bazar` year DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `permohonan_bazar`
--

-- --------------------------------------------------------

--
-- Table structure for table `petak_tahunan`
--

CREATE TABLE `petak_tahunan` (
  `id` int UNSIGNED NOT NULL,
  `lokasi_id` int NOT NULL,
  `tahun` year NOT NULL,
  `jumlah_petak` int UNSIGNED NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `petak_tahunan`
--

INSERT INTO `petak_tahunan` (`id`, `lokasi_id`, `tahun`, `jumlah_petak`, `created_at`, `updated_at`) VALUES
(36, 12, '2026', 23, '2026-10-05 01:33:23', '2026-10-05 01:36:26'),
(37, 2, '2026', 122, '2026-10-05 01:33:29', '2026-10-05 01:33:29'),
(38, 1, '2026', 23, '2026-10-05 01:33:33', '2026-10-05 01:33:33'),
(39, 10, '2026', 20, '2026-10-05 01:33:44', '2026-10-05 01:33:44'),
(40, 7, '2026', 14, '2026-10-05 01:33:59', '2026-10-05 01:33:59'),
(41, 6, '2026', 84, '2026-10-05 01:34:06', '2026-10-05 01:34:06'),
(42, 8, '2026', 24, '2026-10-05 01:34:17', '2026-10-05 01:34:17'),
(43, 5, '2026', 40, '2026-10-05 01:34:27', '2026-10-05 01:34:27'),
(44, 4, '2026', 63, '2026-10-05 01:34:35', '2026-10-05 01:34:35'),
(45, 3, '2026', 131, '2026-10-05 01:34:43', '2026-10-05 01:34:43'),
(46, 11, '2026', 22, '2026-10-05 01:34:56', '2026-10-05 01:34:56'),
(47, 13, '2026', 38, '2026-10-05 01:35:05', '2026-10-05 01:35:05'),
(48, 9, '2026', 24, '2026-10-05 01:35:14', '2026-10-05 01:35:14'),
(51, 12, '2027', 23, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(52, 2, '2027', 122, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(53, 1, '2027', 23, '2026-10-05 02:34:20', '2026-10-05 02:35:43'),
(54, 10, '2027', 20, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(55, 7, '2027', 14, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(56, 6, '2027', 84, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(57, 8, '2027', 24, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(58, 5, '2027', 40, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(59, 4, '2027', 63, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(60, 3, '2027', 131, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(61, 11, '2027', 22, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(62, 13, '2027', 38, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(63, 9, '2027', 24, '2026-10-05 02:34:20', '2026-10-05 02:34:20'),
(68, 1, '2028', 23, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(69, 2, '2028', 122, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(70, 3, '2028', 131, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(71, 4, '2028', 63, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(72, 5, '2028', 40, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(73, 6, '2028', 84, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(74, 7, '2028', 14, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(75, 8, '2028', 24, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(76, 9, '2028', 24, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(77, 10, '2028', 20, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(78, 11, '2028', 22, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(79, 12, '2028', 23, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(80, 13, '2028', 38, '2026-10-05 02:58:30', '2026-10-05 02:58:30');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `jabatan`
--
ALTER TABLE `jabatan`
  ADD PRIMARY KEY (`id_jabatan`);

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
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `jabatan`
--
ALTER TABLE `jabatan`
  MODIFY `id_jabatan` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `lokasi_bazar`
--
ALTER TABLE `lokasi_bazar`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `maklumat`
--
ALTER TABLE `maklumat`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `password_otp`
--
ALTER TABLE `password_otp`
  MODIFY `id_otp` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `pengguna`
--
ALTER TABLE `pengguna`
  MODIFY `id_pengguna` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `peniaga`
--
ALTER TABLE `peniaga`
  MODIFY `id_peniaga` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `permohonan_bazar`
--
ALTER TABLE `permohonan_bazar`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `petak_tahunan`
--
ALTER TABLE `petak_tahunan`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=81;

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key` varchar(50) NOT NULL PRIMARY KEY,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
('maintenance_mode', '0');

-- --------------------------------------------------------

--
-- Table structure for table `tetapan_permohonan`
--

CREATE TABLE IF NOT EXISTS `tetapan_permohonan` (
  `id` int NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `tahun` year NOT NULL UNIQUE,
  `tarikh_mula` date NOT NULL,
  `masa_mula` time NOT NULL DEFAULT '08:00:00',
  `tarikh_tutup` date NOT NULL,
  `masa_tutup` time NOT NULL DEFAULT '17:00:00',
  `status` enum('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `catatan` varchar(255) DEFAULT NULL,
  `tarikh_dikemaskini` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
  ADD CONSTRAINT `fk_pengguna_jabatan` FOREIGN KEY (`id_jabatan`) REFERENCES `jabatan` (`id_jabatan`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `permohonan_bazar`
--
ALTER TABLE `permohonan_bazar`
  ADD CONSTRAINT `fk_permohonan_lokasi` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi_bazar` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
