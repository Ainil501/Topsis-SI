-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 05, 2026 at 07:26 AM
-- Server version: 8.0.30
-- PHP Version: 8.1.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `si_database`
--

-- --------------------------------------------------------

--
-- Table structure for table `tabel_nilai`
--

CREATE TABLE `tabel_nilai` (
  `id_nilai` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_kriteria` int NOT NULL,
  `id_pekerja` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `r_C1` decimal(10,6) DEFAULT NULL,
  `r_C2` decimal(10,6) DEFAULT NULL,
  `r_C3` decimal(10,6) DEFAULT NULL,
  `r_C4` decimal(10,6) DEFAULT NULL,
  `r_C5` decimal(10,6) DEFAULT NULL,
  `y_C1` decimal(10,6) DEFAULT NULL,
  `y_C2` decimal(10,6) DEFAULT NULL,
  `y_C3` decimal(10,6) DEFAULT NULL,
  `y_C4` decimal(10,6) DEFAULT NULL,
  `y_C5` decimal(10,6) DEFAULT NULL,
  `d_positif` decimal(10,6) DEFAULT NULL,
  `d_negatif` decimal(10,6) DEFAULT NULL,
  `preferensi` decimal(10,6) DEFAULT NULL,
  `ranking` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tabel_nilai`
--

INSERT INTO `tabel_nilai` (`id_nilai`, `id_kriteria`, `id_pekerja`, `r_C1`, `r_C2`, `r_C3`, `r_C4`, `r_C5`, `y_C1`, `y_C2`, `y_C3`, `y_C4`, `y_C5`, `d_positif`, `d_negatif`, `preferensi`, `ranking`) VALUES
('NIL-P0001', 1, 'P0001', '0.237356', '0.039043', '0.448966', '0.220601', '0.393530', '0.949425', '0.156174', '1.346898', '0.661802', '1.574121', '2.241886', '2.009147', '0.472626', 6),
('NIL-P0002', 1, 'P0002', '0.474713', '0.468521', '0.391406', '0.330901', '0.345961', '1.898851', '1.874085', '1.174219', '0.992702', '1.383843', '0.543619', '2.763131', '0.835603', 1),
('NIL-P0003', 1, 'P0003', '0.237356', '0.117130', '0.385650', '0.407263', '0.056219', '0.949425', '0.468521', '1.156951', '1.221788', '0.224874', '2.483040', '1.242684', '0.333542', 10),
('NIL-P0004', 1, 'P0004', '0.237356', '0.195217', '0.155411', '0.288478', '0.302716', '0.949425', '0.780869', '0.466234', '0.865433', '1.210862', '1.966318', '1.373503', '0.411250', 8),
('NIL-P0005', 1, 'P0005', '0.118678', '0.234261', '0.299311', '0.254539', '0.367583', '0.474713', '0.937043', '0.897932', '0.763617', '1.470333', '1.955842', '1.756922', '0.473211', 5),
('NIL-P0006', 1, 'P0006', '0.356034', '0.546608', '0.287799', '0.229085', '0.216225', '1.424138', '2.186433', '0.863396', '0.687256', '0.864902', '1.019347', '2.525352', '0.712431', 2),
('NIL-P0007', 1, 'P0007', '0.237356', '0.234261', '0.299311', '0.407263', '0.276769', '0.949425', '0.937043', '0.897932', '1.221788', '1.107074', '1.801899', '1.526210', '0.458582', 7),
('NIL-P0008', 1, 'P0008', '0.474713', '0.507565', '0.017268', '0.339385', '0.397855', '1.898851', '2.030259', '0.051804', '1.018156', '1.591419', '1.352717', '2.729336', '0.668618', 3),
('NIL-P0009', 1, 'P0009', '0.356034', '0.234261', '0.448966', '0.220601', '0.220550', '1.424138', '0.937043', '1.346898', '0.661802', '0.882200', '1.529572', '1.983455', '0.564600', 4),
('NIL-P0010', 1, 'P0010', '0.237356', '0.078087', '0.092096', '0.381809', '0.406504', '0.949425', '0.312348', '0.276287', '1.145426', '1.626015', '2.407011', '1.506374', '0.384929', 9);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `tabel_nilai`
--
ALTER TABLE `tabel_nilai`
  ADD PRIMARY KEY (`id_nilai`),
  ADD UNIQUE KEY `uq_bobot_pekerja` (`id_kriteria`,`id_pekerja`),
  ADD KEY `fk_nilai_pekerja` (`id_pekerja`),
  ADD KEY `fk_nilai_kriteria` (`id_kriteria`) USING BTREE;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tabel_nilai`
--
ALTER TABLE `tabel_nilai`
  ADD CONSTRAINT `fk_nilai_bobot` FOREIGN KEY (`id_kriteria`) REFERENCES `tabel_kriteria` (`id_kriteria`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_nilai_pekerja` FOREIGN KEY (`id_pekerja`) REFERENCES `tabel_pekerja` (`id_pekerja`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
