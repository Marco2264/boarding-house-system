-- Fresh installation into an empty database. No accounts or sample records.
SET NAMES utf8mb4;

CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff') NOT NULL DEFAULT 'staff',
  `permissions` text DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `login_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_agent` varchar(512) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `success` tinyint(1) NOT NULL,
  `attempted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_login_attempt_date` (`attempted_at`),
  KEY `idx_login_attempt_user` (`username`,`success`,`attempted_at`),
  KEY `idx_login_attempt_ip` (`ip_address`,`success`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `login_limits` (
  `scope` enum('ip','username') NOT NULL,
  `scope_key` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `failures` int(10) unsigned NOT NULL DEFAULT 0,
  `reset_after` bigint(20) unsigned NOT NULL DEFAULT 0,
  `last_failure` bigint(20) unsigned NOT NULL DEFAULT 0,
  `locked_until` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`scope`,`scope_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rooms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_name` varchar(100) NOT NULL,
  `capacity` int(10) unsigned NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `monthly_price` decimal(10,2) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `billing_type` enum('per_occupant','per_room') NOT NULL DEFAULT 'per_occupant',
  `under_maintenance` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_room_name` (`room_name`),
  CONSTRAINT `chk_rooms_capacity` CHECK (`capacity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `boarders` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(150) NOT NULL,
  `age` tinyint(3) unsigned DEFAULT NULL,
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
  `billing_stay` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `entity_type` varchar(30) NOT NULL,
  `entity_id` int(10) unsigned NOT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `action_type` varchar(12) GENERATED ALWAYS AS (case when `action` in ('login','logout','signed_in','signed_out') then 'login' when `action` in ('payment','receipt_recorded','advance_payment','payment_recorded') then 'payment' when `action` in ('delete','deleted','removed') then 'delete' when `action` in ('access','accessed','viewed','downloaded','exported','retrieved') then 'access' when `action` in ('create','created','submitted','assigned','booking_checkin','charge_created') then 'create' else 'update' end) STORED,
  PRIMARY KEY (`id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_dashboard_activity_date` (`created_at`,`id`),
  KEY `idx_dashboard_actor_date` (`user_id`,`created_at`,`id`),
  KEY `idx_activity_type_date` (`action_type`,`created_at`,`id`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `bookings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(150) NOT NULL,
  `contact_number` varchar(30) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `room_id` int(10) unsigned NOT NULL,
  `number_of_occupants` int(10) unsigned NOT NULL DEFAULT 1,
  `intended_move_in_date` date NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled','checked_in') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(10) unsigned DEFAULT NULL,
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
  `mother_contact_number` varchar(30) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_booking_user` (`reviewed_by`),
  KEY `idx_booking_status` (`status`),
  KEY `idx_booking_room` (`room_id`),
  CONSTRAINT `fk_booking_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_booking_user` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_booking_occupants` CHECK (`number_of_occupants` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `history_hidden` (
  `user_id` int(10) unsigned NOT NULL,
  `audit_log_id` bigint(20) unsigned NOT NULL,
  `hidden_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`audit_log_id`),
  KEY `audit_log_id` (`audit_log_id`),
  CONSTRAINT `history_hidden_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `history_hidden_ibfk_2` FOREIGN KEY (`audit_log_id`) REFERENCES `audit_logs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `notification_reads` (
  `user_id` int(10) unsigned NOT NULL,
  `notification_key` varchar(100) NOT NULL,
  `read_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `dismissed` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`,`notification_key`),
  CONSTRAINT `notification_reads_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `room_assignments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int(10) unsigned NOT NULL,
  `boarder_id` int(10) unsigned NOT NULL,
  `assigned_at` date NOT NULL,
  `move_out_date` date DEFAULT NULL,
  `status` enum('active','ended') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `monthly_rent` decimal(10,2) NOT NULL DEFAULT 0.00,
  `active_boarder_id` int(10) unsigned GENERATED ALWAYS AS (case when `status` = 'active' then `boarder_id` else NULL end) STORED,
  `move_out_reason` varchar(1000) DEFAULT NULL,
  `temporary_from_room_id` int(10) unsigned DEFAULT NULL,
  `prior_billing_room_id` int(10) unsigned DEFAULT NULL,
  `prior_monthly_rent` decimal(10,2) DEFAULT NULL,
  `billing_switch_on` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_active_boarder` (`active_boarder_id`),
  KEY `idx_assignment_room_status` (`room_id`,`status`),
  KEY `idx_assignment_boarder_status` (`boarder_id`,`status`),
  CONSTRAINT `fk_assignment_boarder` FOREIGN KEY (`boarder_id`) REFERENCES `boarders` (`id`),
  CONSTRAINT `fk_assignment_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_images` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int(10) unsigned NOT NULL,
  `filename` varchar(80) NOT NULL,
  `mime_type` varchar(30) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `filename` (`filename`),
  KEY `idx_room_images_room` (`room_id`),
  CONSTRAINT `room_images_ibfk_1` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `boarder_id` int(10) unsigned NOT NULL,
  `room_id` int(10) unsigned DEFAULT NULL,
  `payment_month` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_date` date DEFAULT NULL,
  `status` enum('paid','unpaid','overdue') NOT NULL DEFAULT 'unpaid',
  `remarks` varchar(255) DEFAULT NULL,
  `recorded_by` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `due_date` date NOT NULL,
  `extension_until` date DEFAULT NULL,
  `billing_cycle_start` date DEFAULT NULL,
  `settled_on` date DEFAULT NULL,
  `billing_stay` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_boarder_month` (`boarder_id`,`payment_month`,`billing_stay`),
  UNIQUE KEY `uq_boarder_cycle` (`boarder_id`,`billing_cycle_start`,`billing_stay`),
  KEY `fk_payment_room` (`room_id`),
  KEY `fk_payment_user` (`recorded_by`),
  KEY `idx_payment_status` (`status`),
  KEY `idx_payment_month` (`payment_month`),
  KEY `idx_payment_boarder` (`boarder_id`),
  KEY `idx_dashboard_payment_due` (`settled_on`,`due_date`),
  CONSTRAINT `fk_payment_boarder` FOREIGN KEY (`boarder_id`) REFERENCES `boarders` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payment_transactions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` int(10) unsigned NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `paid_on` date NOT NULL,
  `recorded_by` int(10) unsigned NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `voided_by` int(10) unsigned DEFAULT NULL,
  `void_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `amount_given` decimal(10,2) DEFAULT NULL,
  `change_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance_after` decimal(10,2) DEFAULT NULL,
  `refunded_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `recorded_by` (`recorded_by`),
  KEY `voided_by` (`voided_by`),
  KEY `idx_transaction_invoice` (`payment_id`,`voided_at`),
  KEY `idx_dashboard_receipt_date` (`paid_on`,`voided_at`),
  CONSTRAINT `payment_transactions_ibfk_1` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  CONSTRAINT `payment_transactions_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`),
  CONSTRAINT `payment_transactions_ibfk_3` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `system_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `system_name` varchar(100) NOT NULL,
  `logo_filename` varchar(50) DEFAULT NULL,
  `banner_filename` varchar(50) DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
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
  `location_lng` decimal(10,7) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO system_settings(id,system_name) VALUES (1,'Mardia Dorm Nadja');

CREATE OR REPLACE SQL SECURITY INVOKER VIEW billing_assignments AS
SELECT a.*,
    COALESCE(a.temporary_from_room_id, IF(CURRENT_DATE < a.billing_switch_on,a.prior_billing_room_id,NULL),a.room_id) AS billed_room_id,
    IF(CURRENT_DATE < a.billing_switch_on,a.prior_monthly_rent,a.monthly_rent) AS billed_rent
FROM room_assignments a;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW activity_logs AS
SELECT
    a.id, a.user_id, a.action_type,
    CASE
        WHEN a.action = 'receipt_recorded' THEN 'Payment Recorded'
        WHEN a.action = 'advance_payment' THEN 'Advance Payment'
        WHEN a.action = 'login' THEN 'Login'
        WHEN a.action = 'logout' THEN 'Logout'
        WHEN a.entity_type = 'configuration' THEN 'Settings Change'
        ELSE CONCAT(UPPER(LEFT(REPLACE(a.action, '_', ' '), 1)), SUBSTRING(REPLACE(a.action, '_', ' '), 2))
    END AS action_label,
    COALESCE(
        NULLIF(CASE WHEN JSON_TYPE(JSON_EXTRACT(IF(JSON_VALID(a.details), a.details, '{}'), '$.description')) = 'STRING'
            THEN JSON_UNQUOTE(JSON_EXTRACT(a.details, '$.description')) END, ''),
        CASE
            WHEN a.action = 'receipt_recorded' THEN CONCAT('Recorded payment',
                COALESCE(CONCAT(' ₱', FORMAT(CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.details), a.details, '{}'), '$.amount')) AS DECIMAL(16,2)), 2)), ''))
            WHEN a.action = 'advance_payment' THEN 'Recorded advance payment'
            WHEN a.action = 'assigned' THEN 'Assigned client to room'
            WHEN a.action = 'ended' THEN 'Ended room assignment'
            WHEN a.action = 'booking_checkin' THEN 'Checked in booking'
            WHEN a.action = 'submitted' THEN 'Submitted booking'
            WHEN a.action = 'charge_created' THEN 'Created rent bill'
            WHEN a.action = 'login' THEN 'Signed in'
            WHEN a.action = 'logout' THEN 'Signed out'
            ELSE CONCAT(UPPER(LEFT(a.action, 1)), SUBSTRING(REPLACE(a.action, '_', ' '), 2), ' ',
                CASE a.entity_type WHEN 'boarder' THEN 'client' WHEN 'configuration' THEN 'settings'
                    WHEN 'assignment' THEN 'room assignment' ELSE REPLACE(a.entity_type, '_', ' ') END)
        END
    ) AS description,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.details), a.details, '{}'), '$.ip_address')), '0.0.0.0') AS ip_address,
    a.created_at
FROM audit_logs a;
