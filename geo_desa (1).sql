-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 11, 2025 at 01:30 PM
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
-- Database: `geo_desa`
--

-- --------------------------------------------------------

--
-- Table structure for table `agendas`
--

CREATE TABLE `agendas` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `title` varchar(190) NOT NULL,
  `date_start` date DEFAULT NULL,
  `date_end` date DEFAULT NULL,
  `location` varchar(190) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `agendas`
--

INSERT INTO `agendas` (`id`, `user_id`, `title`, `date_start`, `date_end`, `location`, `description`, `created_at`) VALUES
(1, 7, 'test agenda', '2025-10-10', '2025-10-10', 'Lebak Banten', 'iya', '2025-10-10 13:00:45');

-- --------------------------------------------------------

--
-- Table structure for table `desa`
--

CREATE TABLE `desa` (
  `id` int(10) UNSIGNED NOT NULL,
  `kecamatan_id` int(10) UNSIGNED NOT NULL,
  `kode` varchar(16) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `geopoint`
--

CREATE TABLE `geopoint` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `desa_id` int(10) UNSIGNED DEFAULT NULL,
  `nama` varchar(150) NOT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `geopoint`
--

INSERT INTO `geopoint` (`id`, `desa_id`, `nama`, `kategori`, `lat`, `lng`, `metadata`, `created_at`) VALUES
(8, NULL, 'Kantor Desa Neglasari', 'Kantor', -6.8289280, 106.3521240, NULL, '2025-10-16 04:06:30'),
(9, NULL, 'Kasepuhan Cicarucub', 'Kasepuhan', -6.8237540, 106.3559690, NULL, '2025-10-16 04:14:01'),
(10, NULL, 'Masjid Jami Nurul  Hidayah', 'Fasilitas Sosial', -6.8225770, 106.3555710, NULL, '2025-10-16 04:15:04'),
(11, NULL, 'Endi Rustandi', 'Rumah', -6.8225660, 106.3550350, NULL, '2025-11-27 15:07:31');

-- --------------------------------------------------------

--
-- Table structure for table `kecamatan`
--

CREATE TABLE `kecamatan` (
  `id` int(10) UNSIGNED NOT NULL,
  `kode` varchar(16) NOT NULL,
  `nama` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `layer_geojson`
--

CREATE TABLE `layer_geojson` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `geojson` longtext NOT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `filename` varchar(255) DEFAULT NULL,
  `size_bytes` bigint(20) UNSIGNED DEFAULT NULL,
  `uploaded_by` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `layer_geojson`
--

INSERT INTO `layer_geojson` (`id`, `user_id`, `name`, `notes`, `geojson`, `is_public`, `created_at`, `updated_at`, `filename`, `size_bytes`, `uploaded_by`) VALUES
(1, 7, 'test', NULL, '{\"type\":\"FeatureCollection\",\"features\":[{\"type\":\"Feature\",\"properties\":{\"name\":\"Sawah carteng\",\"category\":\"sawah\",\"color\":\"#22c55e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Polygon\",\"coordinates\":[[[106.347958,-6.83054],[106.347802,-6.830924],[106.347834,-6.83102],[106.348177,-6.830711],[106.348113,-6.830562],[106.347958,-6.83054]]]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"Masjid\",\"category\":\"fasilitas\",\"color\":\"#0ea5e9\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Point\",\"coordinates\":[106.348375,-6.830389]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"sungai Cicantra\",\"category\":\"sungai\",\"color\":\"#02067e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"LineString\",\"coordinates\":[[106.348006,-6.829724],[106.348113,-6.830235],[106.348365,-6.8308],[106.348242,-6.831103],[106.34785,-6.831369],[106.347781,-6.831923]]}}]}', 1, '2025-10-01 10:09:58', NULL, NULL, NULL, NULL),
(2, 7, 'test', NULL, '{\"type\":\"FeatureCollection\",\"features\":[{\"type\":\"Feature\",\"properties\":{\"name\":\"Sawah carteng\",\"category\":\"sawah\",\"color\":\"#22c55e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Polygon\",\"coordinates\":[[[106.347958,-6.83054],[106.347802,-6.830924],[106.347834,-6.83102],[106.348177,-6.830711],[106.348113,-6.830562],[106.347958,-6.83054]]]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"Masjid\",\"category\":\"fasilitas\",\"color\":\"#0ea5e9\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Point\",\"coordinates\":[106.348375,-6.830389]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"sungai Cicantra\",\"category\":\"sungai\",\"color\":\"#02067e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"LineString\",\"coordinates\":[[106.348006,-6.829724],[106.348113,-6.830235],[106.348365,-6.8308],[106.348242,-6.831103],[106.34785,-6.831369],[106.347781,-6.831923]]}}]}', 1, '2025-10-01 10:10:09', NULL, NULL, NULL, NULL),
(3, 7, 'sssss', NULL, '{\"type\":\"FeatureCollection\",\"features\":[{\"type\":\"Feature\",\"properties\":{\"id\":50,\"name\":\"Ukkasyah2\",\"category\":\"Infrastruktur\",\"description\":\"ini model peta\",\"area_m2\":5473095.59,\"updated_at\":\"2025-09-21 08:17:00\"},\"geometry\":{\"type\":\"Point\",\"coordinates\":[106.355342,-6.822651]}}]}', 1, '2025-10-01 10:11:43', NULL, NULL, NULL, NULL),
(4, 7, 'qqqq', NULL, '{\"type\":\"FeatureCollection\",\"features\":[]}', 1, '2025-10-01 10:17:40', NULL, NULL, NULL, NULL),
(5, 7, '1223131313', NULL, '{\"type\":\"FeatureCollection\",\"features\":[{\"type\":\"Feature\",\"properties\":{\"name\":\"Sawah carteng\",\"category\":\"sawah\",\"color\":\"#22c55e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Polygon\",\"coordinates\":[[[106.347958,-6.83054],[106.347802,-6.830924],[106.347834,-6.83102],[106.348177,-6.830711],[106.348113,-6.830562],[106.347958,-6.83054]]]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"Masjid\",\"category\":\"fasilitas\",\"color\":\"#0ea5e9\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Point\",\"coordinates\":[106.348375,-6.830389]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"sungai Cicantra\",\"category\":\"sungai\",\"color\":\"#02067e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"LineString\",\"coordinates\":[[106.348006,-6.829724],[106.348113,-6.830235],[106.348365,-6.8308],[106.348242,-6.831103],[106.34785,-6.831369],[106.347781,-6.831923]]}}]}', 0, '2025-10-01 10:17:58', NULL, NULL, NULL, NULL),
(6, 7, '1111', NULL, '{\"type\":\"FeatureCollection\",\"features\":[{\"type\":\"Feature\",\"properties\":{\"name\":\"Sawah carteng\",\"category\":\"sawah\",\"color\":\"#22c55e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Polygon\",\"coordinates\":[[[106.347958,-6.83054],[106.347802,-6.830924],[106.347834,-6.83102],[106.348177,-6.830711],[106.348113,-6.830562],[106.347958,-6.83054]]]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"Masjid\",\"category\":\"fasilitas\",\"color\":\"#0ea5e9\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"Point\",\"coordinates\":[106.348375,-6.830389]}},{\"type\":\"Feature\",\"properties\":{\"name\":\"sungai Cicantra\",\"category\":\"sungai\",\"color\":\"#02067e\",\"parent\":\"\",\"description\":\"\"},\"geometry\":{\"type\":\"LineString\",\"coordinates\":[[106.348006,-6.829724],[106.348113,-6.830235],[106.348365,-6.8308],[106.348242,-6.831103],[106.34785,-6.831369],[106.347781,-6.831923]]}}]}', 1, '2025-10-03 14:11:12', NULL, NULL, NULL, NULL),
(7, NULL, 'retetetette', NULL, '', 1, '2025-10-04 02:11:52', NULL, '1759543912_peta-proyek__1_.geojson', 1034, 7),
(8, NULL, 'satu', NULL, '', 1, '2025-10-04 03:11:57', NULL, '1759547517_peta-proyek.geojson', 842, 7),
(9, NULL, 'Peta Sosial Desa', NULL, '', 1, '2025-10-11 13:38:12', NULL, '1760189892_geopoints-20251011_203740.geojson', 351, 7),
(10, NULL, 'ttttt', NULL, '', 1, '2025-10-15 13:07:52', NULL, '1760533672_geopoints-20251015_200721.geojson', 488, 7),
(11, NULL, 'Fasilitas Umum dan Sosial', NULL, '', 1, '2025-10-16 04:15:50', NULL, '1760588150_geopoints_20251016_111525.geojson', 529, 7),
(12, NULL, 'batas 1', NULL, '', 1, '2025-10-29 10:53:10', NULL, '1761735190_geopoints-20251011_203740.geojson', 351, 7),
(13, NULL, 'ckckckck', NULL, '', 1, '2025-10-29 10:53:44', NULL, '1761735224_peta-proyek.geojson', 842, 7),
(14, NULL, 'test1234', NULL, '', 1, '2025-11-05 07:00:26', NULL, '1762326026_tetst1234.geojson', 115865, 7),
(15, NULL, 'testdeui', NULL, '', 1, '2025-11-05 07:10:56', NULL, '1762326656_WADMKD_Sukamulya.geojson', 115872, 7),
(16, NULL, 'testtt12', NULL, '', 1, '2025-11-05 07:20:01', NULL, '1762327201_testdasar.geojson', 115865, 7),
(17, NULL, 'hasilkonvert', NULL, '', 1, '2025-11-05 07:43:33', NULL, '1762328613_geodesa_ready.geojson', 289316, 7),
(18, NULL, 'tetetet', NULL, '', 1, '2025-11-05 14:12:57', NULL, '1762351977_geodesa_ready.geojson', 289316, 7),
(19, NULL, '1212121', NULL, '', 1, '2025-11-06 13:43:33', NULL, '1762436613_peta1.geojson', 300917, 7),
(20, NULL, 'Batas Desa Wanasari', NULL, '', 1, '2025-11-07 14:03:31', NULL, '1762524211_wanasari_peta.geojson', 117190, 7),
(21, NULL, 'Batas Wanasari', NULL, '', 1, '2025-11-07 14:12:03', NULL, '1762524723_wanasariok.geojson', 103668, 7);

-- --------------------------------------------------------

--
-- Table structure for table `layer_project`
--

CREATE TABLE `layer_project` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `layer_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `slug` varchar(160) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `config` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`config`)),
  `is_public` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `ip` varbinary(16) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `username`, `ip`, `user_agent`, `created_at`) VALUES
(6, 'endirustandi89@gmail.com', 0x244b0035, NULL, '2025-10-01 09:50:03'),
(8, 'endirustandi89@gmail.com', 0x244b0035, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '2025-10-01 09:59:38'),
(9, 'ukkasyah@gmail.com', 0x244b0035, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '2025-10-01 09:59:49'),
(11, 'endirustandi89@gmail.com', 0x244b0035, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '2025-10-01 10:00:42'),
(12, 'endirustandi89@gmail.com', 0x244b0035, NULL, '2025-10-01 12:09:02'),
(13, 'endirustandi89@gmail.com', 0x3d051a03, NULL, '2025-10-01 15:37:46'),
(14, 'admin@examlple.com', 0x244b0540, NULL, '2025-10-29 13:32:00'),
(16, 'admin@examlple.com', 0x244b0540, NULL, '2025-10-29 13:32:15'),
(17, 'superadmin@citradesa.local', 0x244b0540, NULL, '2025-10-29 13:32:57'),
(18, 'admin@examlple.com', 0x244b0540, NULL, '2025-10-29 13:35:15'),
(22, 'admin', 0x244b0540, NULL, '2025-10-29 13:48:53'),
(23, 'admin', 0x244b0540, NULL, '2025-10-29 13:48:59'),
(24, 'admin', 0x244b0540, NULL, '2025-10-29 13:52:25'),
(25, 'admin', 0x244b0540, NULL, '2025-10-29 13:52:40'),
(26, 'admin', 0x244b0540, NULL, '2025-10-30 00:57:45'),
(27, 'admin', 0x244b0540, NULL, '2025-10-30 00:58:14'),
(28, 'admin', 0x24474642, NULL, '2025-11-04 13:33:52'),
(29, 'admin', 0xb4fcea53, NULL, '2025-11-27 06:12:53'),
(30, 'admin', 0xb4fcea53, NULL, '2025-11-27 06:12:59'),
(31, 'admin', 0xb4fcea53, NULL, '2025-11-27 06:14:56'),
(32, 'admin', 0xb4fcea53, NULL, '2025-11-27 06:15:02'),
(33, 'admin', 0x00000000000000000000000000000001, NULL, '2025-12-11 07:52:46'),
(34, 'yanto', 0x00000000000000000000000000000001, NULL, '2025-12-11 08:01:41'),
(35, 'yanto', 0x00000000000000000000000000000001, NULL, '2025-12-11 08:01:45'),
(36, 'yanto', 0x00000000000000000000000000000001, NULL, '2025-12-11 08:01:52'),
(37, 'putri', 0x00000000000000000000000000000001, NULL, '2025-12-11 08:02:43');

-- --------------------------------------------------------

--
-- Table structure for table `potensi_desa`
--

CREATE TABLE `potensi_desa` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `desa_id` int(10) UNSIGNED NOT NULL,
  `kategori` enum('UMKM','Pariwisata','Pertanian','Perikanan','Peternakan','SDA','Lainnya') NOT NULL DEFAULT 'Lainnya',
  `nama` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_drawings`
--

CREATE TABLE `project_drawings` (
  `id` bigint(20) NOT NULL,
  `tematik_id` bigint(20) NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(160) NOT NULL,
  `geojson` longtext NOT NULL,
  `geojson_url` varchar(600) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `area_m2` double DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `public_hits`
--

CREATE TABLE `public_hits` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `slug` varchar(64) DEFAULT NULL,
  `map_id` bigint(20) UNSIGNED DEFAULT NULL,
  `path` varchar(190) NOT NULL,
  `ip` varbinary(16) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `referer` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `public_hits`
--

INSERT INTO `public_hits` (`id`, `user_id`, `slug`, `map_id`, `path`, `ip`, `user_agent`, `referer`, `created_at`) VALUES
(1, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-10 14:19:05'),
(2, 7, 'neglasari', 16, '/public/tematik.php?id=16&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 14:25:53'),
(3, 7, 'neglasari', 18, '/public/tematik.php?id=18&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 14:26:01'),
(4, 7, 'neglasari', 25, '/public/tematik.php?id=25&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 14:26:05'),
(5, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-10 14:33:01'),
(6, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 14:34:21'),
(7, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'WhatsApp/2.2535.3 W', '', '2025-10-10 14:53:44'),
(8, 7, 'neglasari', 19, '/public/tematik.php?id=19&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 14:53:59'),
(9, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 14:54:16'),
(10, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', '', '2025-10-10 22:38:22'),
(11, 7, 'neglasari', 19, '/public/tematik.php?id=19&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 22:38:28'),
(12, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-10 23:40:46'),
(13, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-10 23:51:59'),
(14, 7, 'neglasari', 19, '/public/tematik.php?id=19&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 23:52:06'),
(15, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-10 23:55:26'),
(16, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 00:18:10'),
(17, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', '', '2025-10-11 01:54:12'),
(18, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=neglasari', '2025-10-11 01:54:20'),
(19, 7, NULL, 27, '/embed/tematik.php?id=27&theme=dark&basemap=osm&legend=1&controls=1&title=1', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://tridigitallebak.web.id/peta-desa.html', '2025-10-11 03:04:47'),
(20, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 03:34:03'),
(21, 7, NULL, 27, '/embed/tematik.php?id=27&theme=dark&basemap=osm&legend=1&controls=1&title=1', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://tridigitallebak.web.id/peta-desa.html', '2025-10-11 03:53:17'),
(22, 7, 'neglasari', 27, '/public/tematik.php?id=27&slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 03:55:30'),
(23, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 04:27:14'),
(24, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/user/profile/public_share.php', '2025-10-11 07:06:03'),
(25, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 07:10:37'),
(26, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 07:24:24'),
(27, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 08:53:52'),
(28, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 08:54:05'),
(29, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 09:05:00'),
(30, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=27&slug=petakita', '2025-10-11 09:05:04'),
(31, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 10:11:59'),
(32, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 10:32:11'),
(33, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 10:55:16'),
(34, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 10:55:33'),
(35, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 11:05:48'),
(36, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 11:06:15'),
(37, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 11:51:41'),
(38, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 12:04:09'),
(39, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 12:05:13'),
(40, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=27&slug=petakita', '2025-10-11 12:47:01'),
(41, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 12:48:11'),
(42, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 13:03:49'),
(43, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 13:06:02'),
(44, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', '', '2025-10-11 13:56:48'),
(45, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 13:56:53'),
(46, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-11 14:27:56'),
(47, 7, 'petakita', 28, '/public/tematik.php?id=28&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 14:28:05'),
(48, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 14:28:21'),
(49, 7, 'petakita', 29, '/public/tematik.php?id=29&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-11 14:29:55'),
(50, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-12 02:38:15'),
(51, 7, 'petakita', 29, '/public/tematik.php?id=29&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-12 02:38:34'),
(52, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/user/dashboard.php', '2025-10-16 03:51:19'),
(53, 7, 'petakita', 29, '/public/tematik.php?id=29&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 03:51:28'),
(54, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 04:21:31'),
(55, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 04:21:35'),
(56, 7, 'petakita', 29, '/public/tematik.php?id=29&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 04:21:53'),
(57, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x141b5e89, 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot', '', '2025-10-16 04:23:01'),
(58, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x141b5e89, 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot', '', '2025-10-16 04:23:04'),
(59, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 13:00:41'),
(60, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 14:10:18'),
(61, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 14:10:25'),
(62, 7, 'petakita', 29, '/public/tematik.php?id=29&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 14:16:49'),
(63, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 14:17:00'),
(64, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=27&slug=petakita', '2025-10-16 14:24:37'),
(65, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 14:30:11'),
(66, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=27&slug=petakita', '2025-10-16 14:36:22'),
(67, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 14:36:26'),
(68, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 15:01:55'),
(69, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 15:15:33'),
(70, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 15:48:22'),
(71, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 16:10:56'),
(72, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 16:25:38'),
(73, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=33&slug=petakita', '2025-10-16 16:26:31'),
(74, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', '', '2025-10-16 23:18:20'),
(75, 7, 'petakita', 27, '/public/tematik.php?id=27&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 23:18:27'),
(76, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 23:24:27'),
(77, 7, 'petakita', 31, '/public/tematik.php?id=31&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-16 23:26:53'),
(78, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=31&slug=petakita', '2025-10-16 23:44:10'),
(79, 7, 'petakita', 31, '/public/tematik.php?id=31&slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-17 00:01:03'),
(80, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b0726, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=31&slug=petakita', '2025-10-17 00:01:07'),
(81, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/user/dashboard.php', '2025-10-20 06:21:43'),
(82, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-20 06:21:48'),
(83, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-21 09:46:50'),
(84, 7, 'petakita', NULL, '/p/petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/user/dashboard.php', '2025-10-25 10:56:53'),
(85, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/p/petakita', '2025-10-25 10:57:04'),
(86, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/p/petakita', '2025-10-26 09:45:04'),
(87, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-10-26 11:55:50'),
(88, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-10-26 12:29:56'),
(89, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=33&slug=petakita', '2025-10-26 12:50:07'),
(90, 7, 'petakita', 34, '/public/tematik.php?id=34&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-26 12:50:17'),
(91, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/user/dashboard.php', '2025-10-29 09:26:18'),
(92, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-29 09:26:24'),
(93, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/tematik.php?id=33&slug=petakita', '2025-10-29 09:42:14'),
(94, 7, 'petakita', 34, '/public/tematik.php?id=34&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-29 09:42:21'),
(95, 7, 'petakita', 35, '/public/tematik.php?id=35&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://pemetaan.tridigitallebak.web.id/public/index.php?slug=petakita', '2025-10-29 09:45:19'),
(96, 7, 'petakita', 35, '/public/tematik.php?id=35&slug=petakita', 0xb4fcee87, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-10-29 10:08:42'),
(97, 7, 'petakita', 35, '/public/tematik.php?id=35&slug=petakita', 0x244b0540, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-10-29 13:23:10'),
(98, 7, 'petakita', NULL, '/p/petakita', 0x3d0517ae, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-11-05 05:11:52'),
(99, 7, 'petakita', NULL, '/p/petakita', 0x3d0517ae, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/user/profile/public_share.php', '2025-11-05 05:48:42'),
(100, 7, 'petakita', NULL, '/p/petakita', 0x3d0517ae, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-11-05 12:53:55'),
(101, 7, 'petakita', NULL, '/p/petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/user/dashboard.php', '2025-11-06 12:45:47'),
(102, 7, 'petakita', NULL, '/p/petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/user/dashboard.php', '2025-11-07 06:45:44'),
(103, 7, 'petakita', 49, '/public/tematik.php?id=49&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/p/petakita', '2025-11-07 06:45:53'),
(104, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=49&slug=petakita', '2025-11-07 06:45:59'),
(105, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-07 06:46:03'),
(106, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x7208d759, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/135.0.0.0 Mobile Safari/537.36', '', '2025-11-07 06:46:47'),
(107, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x672408f9, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/28.0 Chrome/130.0.0.0 Mobile Safari/537.36', '', '2025-11-07 06:52:10'),
(108, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x672408f9, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=44&slug=petakita', '2025-11-07 06:53:13'),
(109, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x677d1029, 'Mozilla/5.0 (Linux; Android 13; V2110; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/123.0.6312.118 Mobile Safari/537.36 VivoBrowser/14.9.0.3', '', '2025-11-07 07:01:37'),
(110, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=44&slug=petakita', '2025-11-07 07:09:15'),
(111, 7, 'petakita', 49, '/public/tematik.php?id=49&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-07 07:12:10'),
(112, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x679c0f17, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', '', '2025-11-07 07:32:31'),
(113, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-11-07 07:33:55'),
(114, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0xb606a11f, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36 Edg/142.0.0.0', '', '2025-11-07 07:56:52'),
(115, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0xb6060a03, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', '', '2025-11-07 09:41:09'),
(116, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x7af8281e, 'Mozilla/5.0 (Linux; Android 11; V2026) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/123.0.6312.118 Mobile Safari/537.36 VivoBrowser/14.7.2.0', '', '2025-11-07 10:15:14'),
(117, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0xb4f3044a, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', '', '2025-11-07 11:18:11'),
(118, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x679c0f17, 'Mozilla/5.0 (Linux; U; Android 13; in-id; CPH2333 Build/TP1A.220905.001) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.6422.72 Mobile Safari/537.36 HeyTapBrowser/45.13.2.2', '', '2025-11-07 11:18:13'),
(119, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x679c0f17, 'Mozilla/5.0 (Linux; U; Android 13; in-id; CPH2333 Build/TP1A.220905.001) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.6422.72 Mobile Safari/537.36 HeyTapBrowser/45.13.2.2', 'https://geodesa.web.id/public/tematik.php?id=44&slug=petakita', '2025-11-07 11:18:40'),
(120, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x67240bdf, 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', '', '2025-11-07 12:14:00'),
(121, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=49&slug=petakita', '2025-11-07 12:36:04'),
(122, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=49&slug=petakita', '2025-11-07 14:13:55'),
(123, 7, 'petakita', 56, '/public/tematik.php?id=56&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-07 14:14:09'),
(124, 7, 'petakita', 56, '/public/tematik.php?id=56&slug=petakita', 0x677d1029, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', '', '2025-11-07 14:15:10'),
(125, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=44&slug=petakita', '2025-11-07 14:25:46'),
(126, 7, 'petakita', 56, '/public/tematik.php?id=56&slug=petakita', 0x679c0f17, 'Mozilla/5.0 (Linux; U; Android 13; in-id; CPH2333 Build/TP1A.220905.001) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.6422.72 Mobile Safari/537.36 HeyTapBrowser/45.13.2.2', '', '2025-11-07 14:26:54'),
(127, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x679c0f17, 'Mozilla/5.0 (Linux; U; Android 13; in-id; CPH2333 Build/TP1A.220905.001) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.6422.72 Mobile Safari/537.36 HeyTapBrowser/45.13.2.2', '', '2025-11-07 14:30:33'),
(128, 7, 'petakita', 56, '/public/tematik.php?id=56&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', '', '2025-11-07 14:38:42'),
(129, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x720a1857, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', '', '2025-11-07 16:44:03'),
(130, 7, 'petakita', 56, '/public/tematik.php?id=56&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-11-08 01:51:08'),
(131, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=56&slug=petakita', '2025-11-08 03:11:14'),
(132, 7, 'petakita', 33, '/public/tematik.php?id=33&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-08 03:11:28'),
(133, 7, 'petakita', 44, '/public/tematik.php?id=44&slug=petakita', 0x2a09bac134e000180000000003c50005, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/135.0.0.0 Mobile Safari/537.36', '', '2025-11-08 05:42:10'),
(134, 7, 'petakita', 56, '/public/tematik.php?id=56&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', '', '2025-11-08 07:46:07'),
(135, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-11-08 12:07:35'),
(136, 7, 'petakita', 58, '/public/tematik.php?id=58&slug=petakita', 0x244b01e7, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-08 12:07:39'),
(137, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fce234, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=58&slug=petakita', '2025-11-08 14:56:55'),
(138, 7, 'petakita', 62, '/public/tematik.php?id=62&slug=petakita', 0xb4fce234, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-08 14:57:12'),
(139, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0x244743c8, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', '', '2025-11-09 06:07:55'),
(140, 7, 'petakita', 61, '/public/tematik.php?id=61&slug=petakita', 0x244743c8, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-09 06:08:01'),
(141, 7, 'petakita', 52, '/public/tematik.php?id=52&slug=petakita', 0x244743c8, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-09 06:08:09'),
(142, 7, 'petakita', 58, '/public/tematik.php?id=58&slug=petakita', 0x244743c8, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-09 06:08:20'),
(143, 7, 'petakita', NULL, '/p/petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-27 06:24:04'),
(144, 7, 'petakita', 61, '/public/tematik.php?id=61&slug=petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/p/petakita', '2025-11-27 06:24:11'),
(145, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=61&slug=petakita', '2025-11-27 06:24:16'),
(146, 7, 'petakita', 58, '/public/tematik.php?id=58&slug=petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=petakita', '2025-11-27 06:24:21'),
(147, 7, 'petakita', NULL, '/public/index.php?slug=petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=58&slug=petakita', '2025-11-27 12:22:22'),
(148, 7, 'petakita', NULL, '/p/petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/user/profile/public_share.php', '2025-11-27 12:24:04'),
(149, 7, 'petakita', NULL, '/p/petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-27 13:04:46'),
(150, 7, 'petakita', 58, '/public/tematik.php?id=58&slug=petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/p/petakita', '2025-11-27 13:07:17'),
(151, 7, 'petakita', NULL, '/p/petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-27 13:20:24'),
(152, 7, 'petakita', NULL, '/p/petakita', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-27 13:53:33'),
(153, 7, 'wanasari', NULL, '/p/wanasari', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/user/settings/public_link.php', '2025-11-27 14:20:00'),
(154, 7, 'wanasari', NULL, '/p/wanasari', 0x8cd5fbc3, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/user/dashboard.php', '2025-11-28 03:54:19'),
(155, 7, 'wanasari', 58, '/public/tematik.php?id=58&slug=wanasari', 0x8cd5fbc3, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/p/wanasari', '2025-11-28 03:54:32'),
(156, 7, 'wanasari', 58, '/public/tematik.php?id=58&slug=wanasari', 0x8cd58c89, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/p/wanasari', '2025-11-28 04:35:14'),
(157, 7, 'wanasari', NULL, '/public/index.php?slug=wanasari', 0x8cd58c89, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=58&slug=wanasari', '2025-11-28 04:35:48'),
(158, 7, 'wanasari', 61, '/public/tematik.php?id=61&slug=wanasari', 0x8cd586f7, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=wanasari', '2025-11-28 04:35:56'),
(159, 7, 'wanasari', 58, '/public/tematik.php?id=58&slug=wanasari', 0x8cd586f7, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/p/wanasari', '2025-11-28 04:36:40'),
(160, 7, 'wanasari', NULL, '/p/wanasari', 0x8cd586d5, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/user/dashboard.php', '2025-11-28 05:28:48'),
(161, 7, 'wanasari', 58, '/public/tematik.php?id=58&slug=wanasari', 0x8cd586d5, 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36', 'https://geodesa.web.id/p/wanasari', '2025-11-28 05:28:53'),
(162, 7, 'wanasari', NULL, '/p/wanasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-28 05:44:17'),
(163, 7, 'wanasari', 63, '/public/tematik.php?id=63&slug=wanasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/p/wanasari', '2025-11-28 05:44:22'),
(164, 7, 'wanasari', NULL, '/public/index.php?slug=wanasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=63&slug=wanasari', '2025-11-28 05:46:24'),
(165, 7, 'wanasari', 58, '/public/tematik.php?id=58&slug=wanasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=wanasari', '2025-11-28 05:46:30'),
(166, 7, 'wanasari', 58, '/public/tematik.php?id=58&slug=wanasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-28 05:59:48'),
(167, 7, 'neglasari', NULL, '/p/neglasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/user/profile/public_share.php', '2025-11-28 05:59:56'),
(168, 7, 'neglasari', 61, '/public/tematik.php?id=61&slug=neglasari', 0x8cd586d5, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/p/neglasari', '2025-11-28 06:00:18'),
(169, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/tematik.php?id=61&slug=neglasari', '2025-11-28 06:00:45'),
(170, 7, 'neglasari', 58, '/public/tematik.php?id=58&slug=neglasari', 0x8cd58aca, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=neglasari', '2025-11-28 06:00:49'),
(171, 7, 'neglasari', NULL, '/public/index.php?slug=neglasari', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', '', '2025-11-28 13:22:21'),
(172, 7, 'neglasari', 58, '/public/tematik.php?id=58&slug=neglasari', 0xb4fcea53, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=neglasari', '2025-11-28 13:22:33'),
(173, 7, 'neglasari', 58, '/public/tematik.php?id=58&slug=neglasari', 0xb4fceaea, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=neglasari', '2025-12-01 13:04:25'),
(174, 7, 'neglasari', 58, '/public/tematik.php?id=58&slug=neglasari', 0x244b078f, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', 'https://geodesa.web.id/public/index.php?slug=neglasari', '2025-12-03 05:51:15');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `k` varchar(64) NOT NULL,
  `v` text NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tematik_maps`
--

CREATE TABLE `tematik_maps` (
  `id` bigint(20) NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `layer_id` bigint(20) UNSIGNED DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'lainnya',
  `attribute` varchar(100) NOT NULL,
  `method` enum('unique','quantile') NOT NULL DEFAULT 'quantile',
  `classes` int(11) NOT NULL DEFAULT 5,
  `breaks_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`breaks_json`)),
  `colors_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`colors_json`)),
  `is_public` tinyint(1) NOT NULL DEFAULT 0,
  `map_category` enum('batas_desa','fasilitas','sawah','kebun','hutan','lainnya') NOT NULL DEFAULT 'lainnya',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tematik_maps`
--

INSERT INTO `tematik_maps` (`id`, `user_id`, `layer_id`, `title`, `category`, `attribute`, `method`, `classes`, `breaks_json`, `colors_json`, `is_public`, `map_category`, `created_at`, `updated_at`) VALUES
(58, 7, 21, 'Wanasari', 'lainnya', '1', 'quantile', 5, NULL, NULL, 1, 'batas_desa', '2025-11-08 06:26:01', '2025-11-08 09:46:35'),
(61, 7, 11, 'fasum  dan Fasos', 'lainnya', '1', 'quantile', 5, NULL, NULL, 1, 'fasilitas', '2025-11-08 12:21:27', '2025-11-08 12:21:27'),
(63, 7, 21, 'wwwww', 'lainnya', '12', 'quantile', 5, NULL, NULL, 0, 'batas_desa', '2025-11-27 15:51:51', '2025-11-28 13:22:16');

-- --------------------------------------------------------

--
-- Table structure for table `tematik_map_layers`
--

CREATE TABLE `tematik_map_layers` (
  `id` bigint(20) NOT NULL,
  `tematik_id` bigint(20) NOT NULL,
  `layer_id` bigint(20) DEFAULT NULL,
  `role` enum('primary','overlay') NOT NULL DEFAULT 'primary',
  `attribute` varchar(128) DEFAULT NULL,
  `method` enum('unique','quantile') NOT NULL DEFAULT 'quantile',
  `classes` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `style_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`style_json`)),
  `order_index` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tematik_map_layers`
--

INSERT INTO `tematik_map_layers` (`id`, `tematik_id`, `layer_id`, `role`, `attribute`, `method`, `classes`, `style_json`, `order_index`, `created_at`) VALUES
(1, 61, 11, 'primary', '1', 'quantile', 5, NULL, 0, '2025-11-08 13:26:55'),
(3, 58, 21, 'primary', '1', 'quantile', 5, NULL, 0, '2025-11-08 13:26:55'),
(7, 63, 21, 'primary', NULL, 'quantile', 5, NULL, 0, '2025-11-27 15:51:51');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL DEFAULT '',
  `email` varchar(190) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `share_slug` varchar(64) DEFAULT NULL,
  `share_title` varchar(120) DEFAULT NULL,
  `share_description` text DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('ADMIN','USER','admin','user') NOT NULL DEFAULT 'USER',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `username`, `share_slug`, `share_title`, `share_description`, `password_hash`, `role`, `status`, `created_at`, `updated_at`) VALUES
(1, 'admin', NULL, 'admin', 'admin', 'Peta Admin', NULL, '$2y$10$BY7PVRDbX07XgR.6f1M45OpX9CU2vfmMnE3C48rVTossvJk5Rwpq2', 'ADMIN', 'active', '2025-09-30 15:13:58', '2025-10-29 13:52:01'),
(3, 'Ukkasyah', 'ukkasyah@gmail.com', '', 'ukkasyah', 'Peta Ukkasyah', NULL, '$2y$10$17EIkCCkR9v27UL56tryMum726YYSQXFvenKRzwbHR/IbT4gdUfra', 'USER', 'active', '2025-10-01 05:52:47', '2025-10-10 11:26:59'),
(7, 'endi rustandi', 'endirustandi89@gmail.com', 'endirustandi89', 'neglasari', 'Peta Desa Wanasari Kecamatan Cibeber', 'Kumpulan peta tematik Desa Wanasari (batas wilayah, sawah, perkebunan, dll).', '$2y$10$xyVAhYWwbIEez20YYGb9o.YPhS01.Ry3qyv1H7b5tgIU5uylBxP4e', 'USER', 'active', '2025-10-01 06:04:09', '2025-11-28 05:59:45'),
(8, 'yanto', NULL, 'yanto', NULL, NULL, NULL, '$2y$10$q2UnmLMeSr1pwRr.doeVmO61mkBB3EiqgnPtsnXkgJhZs2kJIJdgC', 'ADMIN', 'active', '2025-12-11 08:01:34', NULL),
(9, 'Putri', NULL, 'putri', NULL, NULL, NULL, '$2y$10$CXW4.1uqe7IPxpSAzTL55OUjl2.H.0r.T6V.SJ0JbTGr3QcxRc0LO', 'ADMIN', 'active', '2025-12-11 08:02:33', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `agendas`
--
ALTER TABLE `agendas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_date` (`date_start`,`date_end`);

--
-- Indexes for table `desa`
--
ALTER TABLE `desa`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode` (`kode`),
  ADD KEY `kecamatan_id` (`kecamatan_id`),
  ADD KEY `nama` (`nama`);

--
-- Indexes for table `geopoint`
--
ALTER TABLE `geopoint`
  ADD PRIMARY KEY (`id`),
  ADD KEY `desa_id` (`desa_id`),
  ADD KEY `kategori` (`kategori`),
  ADD KEY `idx_lat_lng` (`lat`,`lng`);

--
-- Indexes for table `kecamatan`
--
ALTER TABLE `kecamatan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode` (`kode`);

--
-- Indexes for table `layer_geojson`
--
ALTER TABLE `layer_geojson`
  ADD PRIMARY KEY (`id`),
  ADD KEY `is_public` (`is_public`),
  ADD KEY `idx_lg_uploaded_by` (`uploaded_by`);

--
-- Indexes for table `layer_project`
--
ALTER TABLE `layer_project`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_project_slug` (`slug`),
  ADD KEY `idx_layer` (`layer_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `username` (`username`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `potensi_desa`
--
ALTER TABLE `potensi_desa`
  ADD PRIMARY KEY (`id`),
  ADD KEY `desa_id` (`desa_id`),
  ADD KEY `kategori` (`kategori`),
  ADD KEY `nama` (`nama`);

--
-- Indexes for table `project_drawings`
--
ALTER TABLE `project_drawings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pd_tematik` (`tematik_id`),
  ADD KEY `idx_pd_user` (`user_id`);

--
-- Indexes for table `public_hits`
--
ALTER TABLE `public_hits`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_date` (`user_id`,`created_at`),
  ADD KEY `idx_slug_date` (`slug`,`created_at`),
  ADD KEY `idx_map_date` (`map_id`,`created_at`),
  ADD KEY `idx_path_date` (`path`,`created_at`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`k`);

--
-- Indexes for table `tematik_maps`
--
ALTER TABLE `tematik_maps`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tm_user` (`user_id`),
  ADD KEY `idx_tm_layer` (`layer_id`),
  ADD KEY `idx_tematik_maps_category` (`category`),
  ADD KEY `idx_tematik_maps_public_cat` (`is_public`,`map_category`);

--
-- Indexes for table `tematik_map_layers`
--
ALTER TABLE `tematik_map_layers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tml_tematik` (`tematik_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `uq_user_email` (`email`),
  ADD UNIQUE KEY `share_slug` (`share_slug`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `agendas`
--
ALTER TABLE `agendas`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `desa`
--
ALTER TABLE `desa`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `geopoint`
--
ALTER TABLE `geopoint`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `kecamatan`
--
ALTER TABLE `kecamatan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `layer_geojson`
--
ALTER TABLE `layer_geojson`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `layer_project`
--
ALTER TABLE `layer_project`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `potensi_desa`
--
ALTER TABLE `potensi_desa`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `project_drawings`
--
ALTER TABLE `project_drawings`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `public_hits`
--
ALTER TABLE `public_hits`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=175;

--
-- AUTO_INCREMENT for table `tematik_maps`
--
ALTER TABLE `tematik_maps`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=64;

--
-- AUTO_INCREMENT for table `tematik_map_layers`
--
ALTER TABLE `tematik_map_layers`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `desa`
--
ALTER TABLE `desa`
  ADD CONSTRAINT `fk_desa_kecamatan` FOREIGN KEY (`kecamatan_id`) REFERENCES `kecamatan` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `geopoint`
--
ALTER TABLE `geopoint`
  ADD CONSTRAINT `fk_geopoint_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `layer_project`
--
ALTER TABLE `layer_project`
  ADD CONSTRAINT `fk_project_layer` FOREIGN KEY (`layer_id`) REFERENCES `layer_geojson` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `potensi_desa`
--
ALTER TABLE `potensi_desa`
  ADD CONSTRAINT `fk_potensi_desa` FOREIGN KEY (`desa_id`) REFERENCES `desa` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `project_drawings`
--
ALTER TABLE `project_drawings`
  ADD CONSTRAINT `fk_pd_tematik` FOREIGN KEY (`tematik_id`) REFERENCES `tematik_maps` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `tematik_maps`
--
ALTER TABLE `tematik_maps`
  ADD CONSTRAINT `fk_tm_layer` FOREIGN KEY (`layer_id`) REFERENCES `layer_geojson` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `tematik_map_layers`
--
ALTER TABLE `tematik_map_layers`
  ADD CONSTRAINT `fk_tml_tematik` FOREIGN KEY (`tematik_id`) REFERENCES `tematik_maps` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
