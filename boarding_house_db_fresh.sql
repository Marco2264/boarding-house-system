-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 08, 2026 at 01:24 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
CREATE DATABASE IF NOT EXISTS `boarding_house_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `boarding_house_db`;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `boarding_house_db`
--

-- --------------------------------------------------------

--
-- Stand-in structure for view `activity_logs`
-- (See below for the actual view)
--
CREATE TABLE `activity_logs` (
`id` bigint(20) unsigned
,`user_id` int(10) unsigned
,`action_type` varchar(12)
,`action_label` varchar(200)
,`description` mediumtext
,`ip_address` mediumtext
,`created_at` timestamp
);

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `entity_type` varchar(30) NOT NULL,
  `entity_id` int(10) UNSIGNED NOT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `action_type` varchar(12) GENERATED ALWAYS AS (case when `action` in ('login','logout','signed_in','signed_out') then 'login' when `action` in ('payment','receipt_recorded','advance_payment','payment_recorded') then 'payment' when `action` in ('delete','deleted','removed') then 'delete' when `action` in ('access','accessed','viewed','downloaded','exported','retrieved') then 'access' when `action` in ('create','created','submitted','assigned','booking_checkin','charge_created') then 'create' else 'update' end) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



-- --------------------------------------------------------

--
-- Stand-in structure for view `billing_assignments`
-- (See below for the actual view)
--
CREATE TABLE `billing_assignments` (
`id` int(10) unsigned
,`room_id` int(10) unsigned
,`boarder_id` int(10) unsigned
,`assigned_at` date
,`move_out_date` date
,`status` enum('active','ended')
,`created_at` timestamp
,`updated_at` timestamp
,`monthly_rent` decimal(10,2)
,`active_boarder_id` int(10) unsigned
,`move_out_reason` varchar(1000)
,`temporary_from_room_id` int(10) unsigned
,`prior_billing_room_id` int(10) unsigned
,`prior_monthly_rent` decimal(10,2)
,`billing_switch_on` date
,`billed_room_id` int(10) unsigned
,`billed_rent` decimal(10,2)
);

-- --------------------------------------------------------

--
-- Table structure for table `boarders`
--

CREATE TABLE `boarders` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `age` tinyint(3) UNSIGNED DEFAULT NULL,
  `permanent_address` varchar(255) NOT NULL,
  `parents_name` varchar(350) DEFAULT NULL,
  `boarder_type` enum('student','working') NOT NULL,
  `contact_number` varchar(30) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `first_name` varchar(70) DEFAULT NULL,
  `middle_initial` varchar(1) DEFAULT NULL,
  `last_name` varchar(70) DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `province_code` varchar(9) DEFAULT NULL,
  `province_name` varchar(100) DEFAULT NULL,
  `city_code` varchar(9) DEFAULT NULL,
  `city_name` varchar(100) DEFAULT NULL,
  `barangay_code` varchar(9) DEFAULT NULL,
  `barangay_name` varchar(150) DEFAULT NULL,
  `address_line` varchar(100) DEFAULT NULL,
  `occupation` varchar(200) DEFAULT NULL,
  `occupation_uri` varchar(120) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `father_first_name` varchar(70) DEFAULT NULL,
  `father_middle_initial` varchar(1) DEFAULT NULL,
  `father_last_name` varchar(70) DEFAULT NULL,
  `mother_first_name` varchar(70) DEFAULT NULL,
  `mother_middle_initial` varchar(1) DEFAULT NULL,
  `mother_last_name` varchar(70) DEFAULT NULL,
  `father_contact_number` varchar(30) DEFAULT NULL,
  `mother_contact_number` varchar(30) DEFAULT NULL,
  `billing_start_date` date DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `billing_stay` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `contact_number` varchar(30) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `number_of_occupants` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `intended_move_in_date` date NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled','checked_in') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `first_name` varchar(70) DEFAULT NULL,
  `middle_initial` varchar(1) DEFAULT NULL,
  `last_name` varchar(70) DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `province_code` varchar(9) DEFAULT NULL,
  `province_name` varchar(100) DEFAULT NULL,
  `city_code` varchar(9) DEFAULT NULL,
  `city_name` varchar(100) DEFAULT NULL,
  `barangay_code` varchar(9) DEFAULT NULL,
  `barangay_name` varchar(150) DEFAULT NULL,
  `address_line` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `boarder_type` enum('student','working') DEFAULT NULL,
  `occupation` varchar(200) DEFAULT NULL,
  `occupation_uri` varchar(120) DEFAULT NULL,
  `parents_name` varchar(350) DEFAULT NULL,
  `reason` varchar(1000) DEFAULT NULL,
  `father_first_name` varchar(70) DEFAULT NULL,
  `father_middle_initial` varchar(1) DEFAULT NULL,
  `father_last_name` varchar(70) DEFAULT NULL,
  `mother_first_name` varchar(70) DEFAULT NULL,
  `mother_middle_initial` varchar(1) DEFAULT NULL,
  `mother_last_name` varchar(70) DEFAULT NULL,
  `father_contact_number` varchar(30) DEFAULT NULL,
  `mother_contact_number` varchar(30) DEFAULT NULL
) ;



-- --------------------------------------------------------

--
-- Table structure for table `email_outbox`
--

CREATE TABLE `email_outbox` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `event_key` varchar(120) NOT NULL,
  `kind` varchar(30) NOT NULL,
  `entity_id` int(10) UNSIGNED NOT NULL,
  `recipient` varchar(254) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `sent_at` datetime DEFAULT NULL,
  `last_error` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `email_settings`
--

CREATE TABLE `email_settings` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `sender_email` varchar(254) NOT NULL DEFAULT '',
  `password_encrypted` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_worker_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `history_hidden`
--

CREATE TABLE `history_hidden` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `audit_log_id` bigint(20) UNSIGNED NOT NULL,
  `hidden_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(50) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_agent` varchar(512) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `success` tinyint(1) NOT NULL,
  `attempted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Table structure for table `login_limits`
--

CREATE TABLE `login_limits` (
  `scope` enum('ip','username') NOT NULL,
  `scope_key` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `failures` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `reset_after` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `last_failure` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` bigint(20) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Table structure for table `notification_reads`
--

CREATE TABLE `notification_reads` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `notification_key` varchar(100) NOT NULL,
  `read_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `dismissed` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(10) UNSIGNED NOT NULL,
  `boarder_id` int(10) UNSIGNED NOT NULL,
  `room_id` int(10) UNSIGNED DEFAULT NULL,
  `payment_month` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_date` date DEFAULT NULL,
  `status` enum('paid','unpaid','overdue') NOT NULL DEFAULT 'unpaid',
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `due_date` date NOT NULL,
  `extension_until` date DEFAULT NULL,
  `billing_cycle_start` date DEFAULT NULL,
  `settled_on` date DEFAULT NULL,
  `billing_stay` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Table structure for table `payment_transactions`
--

CREATE TABLE `payment_transactions` (
  `id` int(10) UNSIGNED NOT NULL,
  `payment_id` int(10) UNSIGNED NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `paid_on` date NOT NULL,
  `recorded_by` int(10) UNSIGNED NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `voided_by` int(10) UNSIGNED DEFAULT NULL,
  `void_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `amount_given` decimal(10,2) DEFAULT NULL,
  `change_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance_after` decimal(10,2) DEFAULT NULL,
  `refunded_amount` decimal(10,2) NOT NULL DEFAULT 0.00
) ;



-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `id` int(10) UNSIGNED NOT NULL,
  `room_name` varchar(100) NOT NULL,
  `capacity` int(10) UNSIGNED NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `monthly_price` decimal(10,2) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `billing_type` enum('per_occupant','per_room') NOT NULL DEFAULT 'per_occupant',
  `under_maintenance` tinyint(1) NOT NULL DEFAULT 0
) ;



-- --------------------------------------------------------

--
-- Table structure for table `room_assignments`
--

CREATE TABLE `room_assignments` (
  `id` int(10) UNSIGNED NOT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `boarder_id` int(10) UNSIGNED NOT NULL,
  `assigned_at` date NOT NULL,
  `move_out_date` date DEFAULT NULL,
  `status` enum('active','ended') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `monthly_rent` decimal(10,2) NOT NULL DEFAULT 0.00,
  `active_boarder_id` int(10) UNSIGNED GENERATED ALWAYS AS (case when `status` = 'active' then `boarder_id` else NULL end) STORED,
  `move_out_reason` varchar(1000) DEFAULT NULL,
  `temporary_from_room_id` int(10) UNSIGNED DEFAULT NULL,
  `prior_billing_room_id` int(10) UNSIGNED DEFAULT NULL,
  `prior_monthly_rent` decimal(10,2) DEFAULT NULL,
  `billing_switch_on` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Table structure for table `room_images`
--

CREATE TABLE `room_images` (
  `id` int(10) UNSIGNED NOT NULL,
  `room_id` int(10) UNSIGNED NOT NULL,
  `filename` varchar(80) NOT NULL,
  `mime_type` varchar(30) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `system_name` varchar(100) NOT NULL,
  `logo_filename` varchar(50) DEFAULT NULL,
  `banner_filename` varchar(50) DEFAULT NULL,
  `updated_by` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `location_address` varchar(255) NOT NULL DEFAULT 'BCC, Baliwasan, Zamboanga City',
  `location_city` varchar(100) NOT NULL DEFAULT 'Zamboanga',
  `location_map_url` varchar(1000) NOT NULL DEFAULT '',
  `font_pair` varchar(30) NOT NULL DEFAULT 'warm',
  `color_scheme` varchar(30) NOT NULL DEFAULT 'earth',
  `theme_background` char(7) NOT NULL DEFAULT '#FBF9F4',
  `theme_surface` char(7) NOT NULL DEFAULT '#FFFDFB',
  `theme_text` char(7) NOT NULL DEFAULT '#2C2520',
  `theme_accent` char(7) NOT NULL DEFAULT '#D97457',
  `location_lat` decimal(10,7) DEFAULT NULL,
  `location_lng` decimal(10,7) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff') NOT NULL DEFAULT 'staff',
  `permissions` text DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- --------------------------------------------------------

--
-- Structure for view `activity_logs`
--
DROP TABLE IF EXISTS `activity_logs`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `activity_logs`  AS SELECT `a`.`id` AS `id`, `a`.`user_id` AS `user_id`, `a`.`action_type` AS `action_type`, CASE WHEN `a`.`action` = 'receipt_recorded' THEN 'Payment Recorded' WHEN `a`.`action` = 'advance_payment' THEN 'Advance Payment' WHEN `a`.`action` = 'login' THEN 'Login' WHEN `a`.`action` = 'logout' THEN 'Logout' WHEN `a`.`entity_type` = 'configuration' THEN 'Settings Change' ELSE concat(ucase(left(replace(`a`.`action`,'_',' '),1)),substr(replace(`a`.`action`,'_',' '),2)) END AS `action_label`, coalesce(nullif(case when json_type(json_extract(if(json_valid(`a`.`details`),`a`.`details`,'{}'),'$.description')) = 'STRING' then json_unquote(json_extract(`a`.`details`,'$.description')) end,''),case when `a`.`action` = 'receipt_recorded' then concat('Recorded payment',coalesce(concat(' ₱',format(cast(json_unquote(json_extract(if(json_valid(`a`.`details`),`a`.`details`,'{}'),'$.amount')) as decimal(16,2)),2)),'')) when `a`.`action` = 'advance_payment' then 'Recorded advance payment' when `a`.`action` = 'assigned' then 'Assigned client to room' when `a`.`action` = 'ended' then 'Ended room assignment' when `a`.`action` = 'booking_checkin' then 'Checked in booking' when `a`.`action` = 'submitted' then 'Submitted booking' when `a`.`action` = 'charge_created' then 'Created rent bill' when `a`.`action` = 'login' then 'Signed in' when `a`.`action` = 'logout' then 'Signed out' else concat(ucase(left(`a`.`action`,1)),substr(replace(`a`.`action`,'_',' '),2),' ',case `a`.`entity_type` when 'boarder' then 'client' when 'configuration' then 'settings' when 'assignment' then 'room assignment' else replace(`a`.`entity_type`,'_',' ') end) end) AS `description`, nullif(json_unquote(json_extract(if(json_valid(`a`.`details`),`a`.`details`,'{}'),'$.ip_address')),'0.0.0.0') AS `ip_address`, `a`.`created_at` AS `created_at` FROM `audit_logs` AS `a` ;

-- --------------------------------------------------------

--
-- Structure for view `billing_assignments`
--
DROP TABLE IF EXISTS `billing_assignments`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `billing_assignments`  AS SELECT `a`.`id` AS `id`, `a`.`room_id` AS `room_id`, `a`.`boarder_id` AS `boarder_id`, `a`.`assigned_at` AS `assigned_at`, `a`.`move_out_date` AS `move_out_date`, `a`.`status` AS `status`, `a`.`created_at` AS `created_at`, `a`.`updated_at` AS `updated_at`, `a`.`monthly_rent` AS `monthly_rent`, `a`.`active_boarder_id` AS `active_boarder_id`, `a`.`move_out_reason` AS `move_out_reason`, `a`.`temporary_from_room_id` AS `temporary_from_room_id`, `a`.`prior_billing_room_id` AS `prior_billing_room_id`, `a`.`prior_monthly_rent` AS `prior_monthly_rent`, `a`.`billing_switch_on` AS `billing_switch_on`, coalesce(`a`.`temporary_from_room_id`,if(curdate() < `a`.`billing_switch_on`,`a`.`prior_billing_room_id`,NULL),`a`.`room_id`) AS `billed_room_id`, if(curdate() < `a`.`billing_switch_on`,`a`.`prior_monthly_rent`,`a`.`monthly_rent`) AS `billed_rent` FROM `room_assignments` AS `a` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_dashboard_activity_date` (`created_at`,`id`),
  ADD KEY `idx_dashboard_actor_date` (`user_id`,`created_at`,`id`),
  ADD KEY `idx_activity_type_date` (`action_type`,`created_at`,`id`);

--
-- Indexes for table `boarders`
--
ALTER TABLE `boarders`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_booking_user` (`reviewed_by`),
  ADD KEY `idx_booking_status` (`status`),
  ADD KEY `idx_booking_room` (`room_id`);

--
-- Indexes for table `email_outbox`
--
ALTER TABLE `email_outbox`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `event_key` (`event_key`),
  ADD KEY `email_pending` (`status`,`available_at`);

--
-- Indexes for table `email_settings`
--
ALTER TABLE `email_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `history_hidden`
--
ALTER TABLE `history_hidden`
  ADD PRIMARY KEY (`user_id`,`audit_log_id`),
  ADD KEY `audit_log_id` (`audit_log_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_login_attempt_date` (`attempted_at`),
  ADD KEY `idx_login_attempt_user` (`username`,`success`,`attempted_at`),
  ADD KEY `idx_login_attempt_ip` (`ip_address`,`success`,`attempted_at`);

--
-- Indexes for table `login_limits`
--
ALTER TABLE `login_limits`
  ADD PRIMARY KEY (`scope`,`scope_key`);

--
-- Indexes for table `notification_reads`
--
ALTER TABLE `notification_reads`
  ADD PRIMARY KEY (`user_id`,`notification_key`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_boarder_month` (`boarder_id`,`payment_month`,`billing_stay`),
  ADD UNIQUE KEY `uq_boarder_cycle` (`boarder_id`,`billing_cycle_start`,`billing_stay`),
  ADD KEY `fk_payment_room` (`room_id`),
  ADD KEY `fk_payment_user` (`recorded_by`),
  ADD KEY `idx_payment_status` (`status`),
  ADD KEY `idx_payment_month` (`payment_month`),
  ADD KEY `idx_payment_boarder` (`boarder_id`),
  ADD KEY `idx_dashboard_payment_due` (`settled_on`,`due_date`);

--
-- Indexes for table `payment_transactions`
--
ALTER TABLE `payment_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `recorded_by` (`recorded_by`),
  ADD KEY `voided_by` (`voided_by`),
  ADD KEY `idx_transaction_invoice` (`payment_id`,`voided_at`),
  ADD KEY `idx_dashboard_receipt_date` (`paid_on`,`voided_at`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_rooms_room_name` (`room_name`);

--
-- Indexes for table `room_assignments`
--
ALTER TABLE `room_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_active_boarder` (`active_boarder_id`),
  ADD KEY `idx_assignment_room_status` (`room_id`,`status`),
  ADD KEY `idx_assignment_boarder_status` (`boarder_id`,`status`);

--
-- Indexes for table `room_images`
--
ALTER TABLE `room_images`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `filename` (`filename`),
  ADD KEY `idx_room_images_room` (`room_id`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `updated_by` (`updated_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_users_role` (`role`),
  ADD KEY `idx_users_status` (`status`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `boarders`
--
ALTER TABLE `boarders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_outbox`
--
ALTER TABLE `email_outbox`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payment_transactions`
--
ALTER TABLE `payment_transactions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `room_assignments`
--
ALTER TABLE `room_assignments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `room_images`
--
ALTER TABLE `room_images`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `fk_booking_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_booking_user` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `history_hidden`
--
ALTER TABLE `history_hidden`
  ADD CONSTRAINT `history_hidden_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `history_hidden_ibfk_2` FOREIGN KEY (`audit_log_id`) REFERENCES `audit_logs` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notification_reads`
--
ALTER TABLE `notification_reads`
  ADD CONSTRAINT `notification_reads_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payment_boarder` FOREIGN KEY (`boarder_id`) REFERENCES `boarders` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payment_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payment_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `payment_transactions`
--
ALTER TABLE `payment_transactions`
  ADD CONSTRAINT `payment_transactions_ibfk_1` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  ADD CONSTRAINT `payment_transactions_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `payment_transactions_ibfk_3` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `room_assignments`
--
ALTER TABLE `room_assignments`
  ADD CONSTRAINT `fk_assignment_boarder` FOREIGN KEY (`boarder_id`) REFERENCES `boarders` (`id`),
  ADD CONSTRAINT `fk_assignment_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `room_images`
--
ALTER TABLE `room_images`
  ADD CONSTRAINT `room_images_ibfk_1` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
INSERT INTO `users` (`id`, `name`, `username`, `email`, `password`, `role`, `permissions`, `status`, `created_at`, `updated_at`) VALUES
(1, 'System Administrator', 'admin', NULL, '$2y$12$H9yoNTEppld085Aa7S0vl.6sHg5zDyxeujBWZyH55EqXcUzHCThfW', 'admin', NULL, 'active', '2026-10-06 12:45:49', '2026-12-07 04:46:00');
INSERT INTO `system_settings` (`id`, `system_name`) VALUES (1, 'Mardia');
INSERT INTO `email_settings` (`id`) VALUES (1);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
