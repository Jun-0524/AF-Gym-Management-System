-- AF Gym Management System | PUBLIC GITHUB SCHEMA
-- New EMPTY database only. Creates all tables and three membership plans.
-- No accounts, passwords, wallet balances, trainer photos, or private records.
-- Create the first administrator via the CLI script: php create_admin.php
-- Uses PHP 8.2+, MySQL/MariaDB. DATETIME represents Malaysia local time.

CREATE DATABASE IF NOT EXISTS `af_gymmanagement_v2_db`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `af_gymmanagement_v2_db`;

CREATE TABLE `users` (
    `user_id` INT NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(20) NULL,
    `role` ENUM('admin','trainer','member') NOT NULL DEFAULT 'member',
    `admin_level` ENUM('super','normal') NULL DEFAULT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trainer_profiles` (
    `profile_id` INT NOT NULL AUTO_INCREMENT,
    `trainer_id` INT NOT NULL,
    `specialization` VARCHAR(150) NULL,
    `experience_years` INT NOT NULL DEFAULT 0,
    `bio` TEXT NULL,
    `certifications` TEXT NULL,
    `session_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `profile_image` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`profile_id`),
    UNIQUE KEY `trainer_id` (`trainer_id`),
    CONSTRAINT `fk_trainer_profiles_user`
        FOREIGN KEY (`trainer_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
    CONSTRAINT `chk_trainer_experience` CHECK (`experience_years` >= 0),
    CONSTRAINT `chk_trainer_price` CHECK (`session_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trainer_availability` (
    `availability_id` INT NOT NULL AUTO_INCREMENT,
    `trainer_id` INT NOT NULL,
    `start_time` DATETIME NOT NULL,
    `end_time` DATETIME NOT NULL,
    `status` ENUM('available','booked') NOT NULL DEFAULT 'available',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `priority_release_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`availability_id`),
    UNIQUE KEY `uq_trainer_start_time` (`trainer_id`, `start_time`),
    INDEX `idx_availability_trainer_status_start` (`trainer_id`, `status`, `start_time`),
    CONSTRAINT `fk_trainer_availability_user`
        FOREIGN KEY (`trainer_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
    CONSTRAINT `chk_availability_time_order` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `membership_plans` (
    `plan_id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(20) NOT NULL,
    `name` VARCHAR(50) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `duration_days` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `vip_free_sessions` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `priority_booking` TINYINT(1) NOT NULL DEFAULT 0,
    `description` VARCHAR(500) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`plan_id`),
    UNIQUE KEY `uq_membership_plans_code` (`code`),
    CONSTRAINT `chk_membership_plan_price` CHECK (`price` >= 0),
    CONSTRAINT `chk_membership_plan_days` CHECK (`duration_days` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `member_wallets` (
    `wallet_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id` INT NOT NULL,
    `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`wallet_id`),
    UNIQUE KEY `uq_wallet_member` (`member_id`),
    CONSTRAINT `fk_wallet_member`
        FOREIGN KEY (`member_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
    CONSTRAINT `chk_wallet_balance` CHECK (`balance` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `wallet_transactions` (
    `transaction_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `wallet_id` BIGINT UNSIGNED NOT NULL,
    `transaction_type` ENUM('top_up','membership_payment','booking_payment','refund') NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `request_key` CHAR(32) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`transaction_id`),
    UNIQUE KEY `uq_wallet_transaction_request` (`request_key`),
    INDEX `idx_wallet_transactions_wallet` (`wallet_id`, `transaction_id`),
    CONSTRAINT `fk_wallet_transaction_wallet`
        FOREIGN KEY (`wallet_id`) REFERENCES `member_wallets`(`wallet_id`) ON DELETE CASCADE,
    CONSTRAINT `chk_wallet_transaction_amount` CHECK (`amount` > 0),
    CONSTRAINT `chk_wallet_transaction_balance` CHECK (`balance_after` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `member_memberships` (
    `membership_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id` INT NOT NULL,
    `plan_id` TINYINT UNSIGNED NOT NULL,
    `list_price_snapshot` DECIMAL(10,2) NOT NULL,
    `free_sessions_total` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `free_sessions_used` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `priority_booking` TINYINT(1) NOT NULL DEFAULT 0,
    `start_at` DATETIME NOT NULL,
    `end_at` DATETIME NOT NULL,
    `status` ENUM('valid','replaced') NOT NULL DEFAULT 'valid',
    `source` ENUM('demo_activation','wallet_payment') NOT NULL DEFAULT 'demo_activation',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `wallet_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (`membership_id`),
    INDEX `idx_membership_member_period` (`member_id`, `status`, `start_at`, `end_at`),
    INDEX `idx_membership_plan` (`plan_id`),
    UNIQUE INDEX `uq_membership_wallet_transaction` (`wallet_transaction_id`),
    CONSTRAINT `fk_membership_member` FOREIGN KEY (`member_id`) REFERENCES `users`(`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_membership_plan` FOREIGN KEY (`plan_id`) REFERENCES `membership_plans`(`plan_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_membership_wallet_transaction` FOREIGN KEY (`wallet_transaction_id`) REFERENCES `wallet_transactions`(`transaction_id`) ON DELETE SET NULL,
    CONSTRAINT `chk_membership_period` CHECK (`end_at` > `start_at`),
    CONSTRAINT `chk_membership_snapshot_price` CHECK (`list_price_snapshot` >= 0),
    CONSTRAINT `chk_membership_free_used` CHECK (`free_sessions_used` <= `free_sessions_total`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trainer_bookings` (
    `booking_id` INT NOT NULL AUTO_INCREMENT,
    `availability_id` INT NULL,
    `member_id` INT NOT NULL,
    `trainer_id` INT NOT NULL,
    `start_time` DATETIME NOT NULL,
    `end_time` DATETIME NOT NULL,
    `session_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('pending','confirmed','declined','cancelled_member','cancelled_trainer') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `payment_method` ENUM('legacy_unpaid','wallet','vip_free') NOT NULL DEFAULT 'legacy_unpaid',
    `payment_status` ENUM('none','paid','refunded','complimentary','restored') NOT NULL DEFAULT 'none',
    `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `payment_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `refund_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `vip_membership_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `booking_request_key` CHAR(32) NULL DEFAULT NULL,
    `priority_booking` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`booking_id`),
    INDEX `idx_bookings_member_start` (`member_id`, `start_time`),
    INDEX `idx_bookings_trainer_start` (`trainer_id`, `start_time`),
    INDEX `idx_bookings_availability` (`availability_id`),
    INDEX `idx_booking_vip_membership` (`vip_membership_id`),
    INDEX `idx_trainer_priority_queue` (`trainer_id`, `status`, `priority_booking`, `created_at`),
    UNIQUE INDEX `uq_booking_payment_transaction` (`payment_transaction_id`),
    UNIQUE INDEX `uq_booking_refund_transaction` (`refund_transaction_id`),
    UNIQUE INDEX `uq_booking_request_key` (`booking_request_key`),
    CONSTRAINT `fk_bookings_availability` FOREIGN KEY (`availability_id`) REFERENCES `trainer_availability`(`availability_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bookings_member` FOREIGN KEY (`member_id`) REFERENCES `users`(`user_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_bookings_trainer` FOREIGN KEY (`trainer_id`) REFERENCES `users`(`user_id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_booking_payment_tx` FOREIGN KEY (`payment_transaction_id`) REFERENCES `wallet_transactions`(`transaction_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_booking_refund_tx` FOREIGN KEY (`refund_transaction_id`) REFERENCES `wallet_transactions`(`transaction_id`) ON DELETE SET NULL,
    CONSTRAINT `fk_booking_vip_cycle` FOREIGN KEY (`vip_membership_id`) REFERENCES `member_memberships`(`membership_id`) ON DELETE SET NULL,
    CONSTRAINT `chk_bookings_start_before_end` CHECK (`end_time` > `start_time`),
    CONSTRAINT `chk_bookings_price_nonnegative` CHECK (`session_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `gym_articles` (
    `article_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `author_id` INT NULL,
    `article_type` ENUM('article','story') NOT NULL DEFAULT 'article',
    `title` VARCHAR(160) NOT NULL,
    `summary` VARCHAR(320) NOT NULL,
    `body` MEDIUMTEXT NOT NULL,
    `cover_image` VARCHAR(255) NULL,
    `status` ENUM('draft','published') NOT NULL DEFAULT 'draft',
    `published_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`article_id`),
    KEY `idx_gym_article_publish` (`status`, `published_at`, `article_id`),
    KEY `idx_gym_article_type` (`article_type`, `status`, `published_at`),
    KEY `idx_gym_article_author` (`author_id`),
    CONSTRAINT `fk_gym_article_author` FOREIGN KEY (`author_id`) REFERENCES `users`(`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Booking notifications are included in this single fresh-install SQL.
CREATE TABLE  `user_notifications` (
    `notification_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `booking_id` INT NULL DEFAULT NULL,
    `notification_type` VARCHAR(40) NOT NULL,
    `title` VARCHAR(120) NOT NULL,
    `message` VARCHAR(400) NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`notification_id`),
    INDEX `idx_notification_user_read` (`user_id`, `is_read`, `created_at`),
    INDEX `idx_notification_booking` (`booking_id`),
    CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_notification_booking` FOREIGN KEY (`booking_id`) REFERENCES `trainer_bookings` (`booking_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Center for Member/Trainer -> Admin messaging.

CREATE TABLE IF NOT EXISTS `support_tickets` (
    `ticket_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `requester_id` INT NOT NULL,
    `category` VARCHAR(40) NOT NULL,
    `subject` VARCHAR(160) NOT NULL,
    `status` ENUM('open','answered','resolved') NOT NULL DEFAULT 'open',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`ticket_id`),
    KEY `idx_support_requester` (`requester_id`, `updated_at`),
    KEY `idx_support_status_updated` (`status`, `updated_at`),
    CONSTRAINT `fk_support_ticket_requester` FOREIGN KEY (`requester_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_messages` (
    `message_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ticket_id` BIGINT UNSIGNED NOT NULL,
    `sender_id` INT NOT NULL,
    `message` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`message_id`),
    KEY `idx_support_messages_thread` (`ticket_id`, `message_id`),
    CONSTRAINT `fk_support_message_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets` (`ticket_id`) ON DELETE CASCADE,
    CONSTRAINT `fk_support_message_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed standard membership plans.
INSERT INTO `membership_plans`
    (`code`,`name`,`price`,`duration_days`,`vip_free_sessions`,`priority_booking`,`description`,`is_active`)
VALUES
    ('basic','Basic',80.00,30,0,0,'Gym access, standard equipment and flexible training hours.',1),
    ('premium','Premium',150.00,30,0,0,'Full gym access, group fitness classes and trainer consultation.',1),
    ('vip','VIP',250.00,30,2,1,'Full gym access, priority booking and two complimentary personal training sessions per membership cycle.',1);
