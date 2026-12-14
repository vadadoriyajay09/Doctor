-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Sep 18, 2026 at 03:36 PM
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
-- Database: `doctor_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `hospitals`
--

CREATE TABLE `hospitals` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(160) NOT NULL,
  `code` varchar(60) NOT NULL,
  `contact_name` varchar(120) DEFAULT NULL,
  `contact_mobile` varchar(25) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `subscription_plan` varchar(40) NOT NULL DEFAULT 'starter',
  `subscription_status` varchar(20) NOT NULL DEFAULT 'active',
  `subscription_expires_at` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `hospitals`
--

INSERT INTO `hospitals` (`id`, `name`, `code`, `contact_name`, `contact_mobile`, `address`, `subscription_plan`, `subscription_status`, `subscription_expires_at`, `is_active`, `created_at`, `updated_at`) VALUES
(2, 'City Care Hospital', 'CITYCARE', NULL, NULL, NULL, 'starter', 'active', '2027-06-14', 1, '2026-06-14 05:38:03', '2026-06-14 05:38:03');

-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE `patients` (
  `id` int(10) UNSIGNED NOT NULL,
  `hospital_id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `mobile` varchar(25) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `age` int(10) UNSIGNED DEFAULT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `weight` decimal(6,2) DEFAULT NULL,
  `height` decimal(6,2) DEFAULT NULL,
  `bmi` decimal(5,2) DEFAULT NULL,
  `blood_group` varchar(5) DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `existing_conditions` text DEFAULT NULL,
  `current_medications` text DEFAULT NULL,
  `medical_history` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `treatment` text DEFAULT NULL,
  `investigation` text DEFAULT NULL,
  `o2_saturation` text DEFAULT NULL,
  `blood_sugar` text DEFAULT NULL,
  `blood_pressure` text DEFAULT NULL,
  `visit_date` date NOT NULL,
  `revisit_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `in_queue` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patients`
--

INSERT INTO `patients` (`id`, `hospital_id`, `full_name`, `mobile`, `email`, `dob`, `age`, `gender`, `weight`, `height`, `bmi`, `blood_group`, `allergies`, `existing_conditions`, `current_medications`, `medical_history`, `diagnosis`, `treatment`, `investigation`, `o2_saturation`, `blood_sugar`, `blood_pressure`, `visit_date`, `revisit_date`, `notes`, `is_deleted`, `created_at`, `updated_at`, `in_queue`) VALUES
(2, 2, 'pratham', '1234567890', 'sas@gmail.com', '2000-05-05', 26, 'Male', 18.00, 552.00, 0.59, 'B-', 'NONE', 'NONE', 'NONE', 'gdgdgf', 'fdgfdgd', 'fdgfdg', 'dgfdgfdg', NULL, NULL, NULL, '2026-06-14', '2026-06-21', '', 0, '2026-06-14 05:44:55', '2026-06-14 06:53:55', NULL),
(3, 2, 'Ridham Kevadiya', '1234567890', 'development.pdf@gmail.com', '2002-05-05', 24, 'Male', 178.00, 178.00, 56.18, 'A-', 'NONE', 'fgf', 'f', 'fgfg', 'dgfg', 'fdg', 'fdgfdg', NULL, NULL, NULL, '2026-06-14', '2026-06-21', '', 0, '2026-06-14 06:01:51', '2026-06-22 05:25:29', NULL),
(4, 2, 'demo', '1234567890', 'development.pdf@gmail.com', '2003-05-22', 23, 'Male', 45.00, 25.00, 720.00, 'A+', 'NONE', 'fgf', 'sdgfsfdg', 'fdsgsfdg', 'fgdgsf', 'fdsgsfdg', 'sdfgsdfg', NULL, NULL, NULL, '2026-06-14', '2026-06-21', '', 0, '2026-06-14 07:03:17', '2026-06-23 05:48:21', NULL),
(6, 2, 'Jay Rameshbhai Koladiya', '8780153596', 'development.pdf@gmail.com', '2003-06-20', 23, 'Male', 15.00, 142.00, 7.44, 'A+', '', '', '', '', '', 'as', 'dasd', NULL, NULL, NULL, '2026-06-20', '2026-06-27', '', 0, '2026-06-20 11:11:42', '2026-06-23 05:47:56', NULL),
(7, 2, 'Jay as Koladiya', '8780153596', 'development.pdf@gmail.com', '2026-06-20', 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', 'asa', 'sasas', NULL, NULL, NULL, '2026-06-20', '2026-06-27', '', 0, '2026-06-20 13:07:29', '2026-06-23 05:48:10', '2026-06-23 05:48:03'),
(8, 2, 'Jay  Koladiya', '1234567890', 'development.pdf@gmail.com', NULL, 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', 'as', 'as', NULL, NULL, NULL, '2026-06-20', '2026-06-27', '', 0, '2026-06-20 13:13:46', '2026-06-22 14:31:41', NULL),
(10, 2, 'rashi r mehta', '1234567890', 'development.pdf@gmail.com', NULL, 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', 'asas', 'sasa', NULL, NULL, NULL, '2026-06-22', '2026-06-30', '', 0, '2026-06-22 05:55:50', '2026-06-23 03:43:40', NULL),
(11, 2, 'lakhan  seth', '1234567890', '', NULL, NULL, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', 'sadasd', '', '', '', '', '2026-06-23', '2026-06-26', '', 0, '2026-06-23 04:22:53', '2026-06-23 04:32:52', NULL),
(12, 2, 'Jay  Koladiya', '1234567890', 'development.pdf@gmail.com', NULL, 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', 'asas', '', '', '', '', '2026-06-23', '2026-06-30', '', 0, '2026-06-23 06:08:27', '2026-06-23 06:08:27', NULL),
(13, 2, 'asasasas  asasasasas', '1234567890', '', NULL, 0, 'Female', NULL, NULL, NULL, '', '', '', '', '', '', 'asas', '', '', '', '', '2026-06-23', '2026-06-30', '', 0, '2026-06-23 06:10:47', '2026-06-23 06:10:47', NULL),
(14, 2, '121212121assdsd  Koladiya', '1234567890', 'development.pdf@gmail.com', NULL, 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', '', '', '', '', '', '2026-06-23', NULL, '', 0, '2026-06-23 06:12:01', '2026-06-23 06:12:01', '2026-06-23 06:12:01'),
(15, 2, 'demo  sdsd', '1234567890', '', NULL, 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', '', '', '', '', '', '2026-06-23', NULL, '', 0, '2026-06-23 06:27:02', '2026-06-23 06:27:02', '2026-06-23 06:27:02'),
(16, 2, 'asas  asas', '1234567890', '', NULL, 0, 'Male', NULL, NULL, NULL, '', '', '', '', '', '', '', '', '', '', '', '2026-06-23', NULL, '', 0, '2026-06-23 06:29:48', '2026-06-23 06:29:48', '2026-06-23 06:29:48');

-- --------------------------------------------------------

--
-- Table structure for table `patient_revisits`
--

CREATE TABLE `patient_revisits` (
  `id` int(10) UNSIGNED NOT NULL,
  `hospital_id` int(10) UNSIGNED NOT NULL,
  `patient_id` int(10) UNSIGNED NOT NULL,
  `visit_date` date NOT NULL,
  `diagnosis` text NOT NULL,
  `treatment` text DEFAULT NULL,
  `investigation` text DEFAULT NULL,
  `o2_saturation` text DEFAULT NULL,
  `blood_sugar` text DEFAULT NULL,
  `blood_pressure` text DEFAULT NULL,
  `next_revisit_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patient_revisits`
--

INSERT INTO `patient_revisits` (`id`, `hospital_id`, `patient_id`, `visit_date`, `diagnosis`, `treatment`, `investigation`, `o2_saturation`, `blood_sugar`, `blood_pressure`, `next_revisit_date`, `notes`, `created_at`, `updated_at`) VALUES
(1, 2, 11, '2026-06-23', 'jkljkl', 'kl;jkljkl', '', NULL, NULL, NULL, '2026-06-26', '', '2026-06-23 04:30:58', '2026-06-23 04:30:58'),
(2, 2, 11, '2026-06-23', 'h1111111111111111111111111', 'ghghghghg', '', NULL, NULL, NULL, NULL, '', '2026-06-23 04:31:18', '2026-06-23 04:31:18'),
(3, 2, 16, '2026-06-25', 'fhggfh', 'gfhgfhf', '', '', '', '', NULL, '', '2026-06-25 12:15:02', '2026-06-25 12:15:02'),
(4, 2, 16, '2026-06-25', 'dfgfd', 'gfdgfd', 'gfdgfd', 'fdgfd', 'gfdg', 'dfgfd', NULL, 'fdgfdg', '2026-06-25 12:15:13', '2026-06-25 12:15:13');

-- --------------------------------------------------------

--
-- Table structure for table `super_admins`
--

CREATE TABLE `super_admins` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `super_admins`
--

INSERT INTO `super_admins` (`id`, `username`, `password_hash`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'admin123', '$2y$10$VIFdXBZjqqOTZ.1xKGfbx.ZFKyE0EKoXWJmufn6fm5FP5oVCj.6nO', 1, '2026-06-14 05:30:38', '2026-06-14 05:30:38');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `hospital_id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(150) DEFAULT NULL,
  `mobile` varchar(25) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('doctor','staff') NOT NULL DEFAULT 'doctor',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `hospital_id`, `full_name`, `mobile`, `email`, `username`, `password`, `role`, `is_active`, `created_at`) VALUES
(1, 2, 'Jay Koladiya', NULL, NULL, 'jay', '$2y$10$KCLFVeKa/V1MlYosDd5I7uMJu6EzvSH8NWtmTk9K3atddHPbU0nJe', 'doctor', 1, '2026-06-14 05:38:29'),
(2, 2, 'nurse', NULL, NULL, 'nurse', '$2y$10$vnFoeeDh24LNdMp7NIdL0u0J5BAigQQ3ms.MFpC8mvh2x4dBGfG2q', 'staff', 1, '2026-06-14 05:40:20');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `hospitals`
--
ALTER TABLE `hospitals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_patient_search` (`full_name`,`mobile`,`email`),
  ADD KEY `idx_gender` (`gender`),
  ADD KEY `idx_visit_date` (`visit_date`),
  ADD KEY `idx_revisit_date` (`revisit_date`),
  ADD KEY `idx_is_deleted` (`is_deleted`),
  ADD KEY `idx_hospital_id` (`hospital_id`),
  ADD KEY `idx_patients_hospital_id` (`hospital_id`);

--
-- Indexes for table `patient_revisits`
--
ALTER TABLE `patient_revisits`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_hospital_id` (`hospital_id`),
  ADD KEY `idx_patient_id` (`patient_id`),
  ADD KEY `idx_visit_date` (`visit_date`),
  ADD KEY `idx_next_revisit_date` (`next_revisit_date`),
  ADD KEY `idx_revisits_hospital_id` (`hospital_id`);

--
-- Indexes for table `super_admins`
--
ALTER TABLE `super_admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_hospital_username` (`hospital_id`,`username`),
  ADD UNIQUE KEY `uq_users_hospital_username` (`hospital_id`,`username`),
  ADD KEY `idx_users_hospital_id` (`hospital_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `hospitals`
--
ALTER TABLE `hospitals`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `patient_revisits`
--
ALTER TABLE `patient_revisits`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `super_admins`
--
ALTER TABLE `super_admins`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `patients`
--
ALTER TABLE `patients`
  ADD CONSTRAINT `fk_patients_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `patient_revisits`
--
ALTER TABLE `patient_revisits`
  ADD CONSTRAINT `fk_patient_revisits_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_patient_revisits_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_hospital` FOREIGN KEY (`hospital_id`) REFERENCES `hospitals` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
