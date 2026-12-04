-- AF Gym Contact Admin / Support Center (safe upgrade)
-- Run ONCE on your existing af_gymmanagement_v2_db using phpMyAdmin > SQL.
-- Does NOT drop or alter existing tables, users, wallets, bookings or photos.
-- Safe to re-run: CREATE TABLE IF NOT EXISTS preserves existing support records.

USE `af_gymmanagement_v2_db`;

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
