-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 08, 2026 at 05:40 AM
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
(36, 12, '2026', 23, 0, 0, 0, '2026-10-05 01:33:23', '2026-10-05 01:36:26'),
(38, 1, '2026', 168, 0, 0, 0, '2026-10-05 01:33:33', '2026-10-05 01:33:33'),
(39, 10, '2026', 20, 0, 0, 0, '2026-10-05 01:33:44', '2026-10-05 01:33:44'),
(41, 6, '2026', 112, 0, 0, 0, '2026-10-05 01:34:06', '2026-10-05 01:34:06'),
(42, 8, '2026', 24, 0, 0, 0, '2026-10-05 01:34:17', '2026-10-05 01:34:17'),
(43, 5, '2026', 40, 0, 0, 0, '2026-10-05 01:34:27', '2026-10-05 01:34:27'),
(44, 4, '2026', 63, 0, 0, 0, '2026-10-05 01:34:35', '2026-10-05 01:34:35'),
(45, 3, '2026', 131, 0, 0, 0, '2026-10-05 01:34:43', '2026-10-05 01:34:43'),
(46, 11, '2026', 22, 0, 0, 0, '2026-10-05 01:34:56', '2026-10-05 01:34:56'),
(47, 13, '2026', 38, 0, 0, 0, '2026-10-05 01:35:05', '2026-10-05 01:35:05'),
(48, 9, '2026', 24, 0, 0, 0, '2026-10-05 01:35:14', '2026-10-05 01:35:14'),
(51, 12, '2027', 24, 20, 0, 4, '2026-10-05 02:34:20', '2026-12-04 03:50:05'),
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
(68, 1, '2028', 168, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(70, 3, '2028', 131, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(71, 4, '2028', 63, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(72, 5, '2028', 40, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(73, 6, '2028', 112, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(75, 8, '2028', 24, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(76, 9, '2028', 24, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(77, 10, '2028', 20, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(78, 11, '2028', 22, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(79, 12, '2028', 23, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30'),
(80, 13, '2028', 38, 0, 0, 0, '2026-10-05 02:58:30', '2026-10-05 02:58:30');

--
-- Indexes for dumped tables
--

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
-- AUTO_INCREMENT for table `petak_tahunan`
--
ALTER TABLE `petak_tahunan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=93;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
