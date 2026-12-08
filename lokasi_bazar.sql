-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 08, 2026 at 05:33 AM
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
(12, 'Dataran Bukit Pasir', 24, 1, '2026-09-30 08:35:49'),
(13, 'Taman Gemilang', 38, 1, '2026-09-30 08:35:49');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `lokasi_bazar`
--
ALTER TABLE `lokasi_bazar`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `lokasi_bazar`
--
ALTER TABLE `lokasi_bazar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
