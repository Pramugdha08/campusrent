-- =============================================================================
-- CampusRent — Shared MySQL / MariaDB Database Schema
-- Owner: Member 4 — Pramugdha Gupta (1CD24CS185) [Modules M7, M8, M9]
-- Stack: MySQL 8.0+ / MariaDB 10.4+ (XAMPP compatible), InnoDB, utf8mb4
--
-- Aligned with:
--   - CampusRent_SRS.pdf (v1.0, SRS-CAMPUSRENT-001)
--   - CampusRent_Detailed_Component_Design.docx (v1.0, M1–M10)
--
-- Contains schema, constraints, indexes, immutability triggers, and reference
-- item categories only. Does NOT insert fake students, balances, or transactions.
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `campusrent`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `campusrent`;

-- -----------------------------------------------------------------------------
-- 1. students (M1 Authentication / M2 Profile / M7 Coin Balance)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `students` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `usn` VARCHAR(20) NOT NULL,
    `branch` VARCHAR(10) NULL DEFAULT NULL,
    `admission_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `expected_graduation_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `coin_balance` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_students_email` (`email`),
    UNIQUE KEY `uq_students_usn` (`usn`),
    CONSTRAINT `chk_students_coin_balance_nonneg` CHECK (`coin_balance` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. categories (M3 Item Listing / M4 Browse & Search)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. items (M3 Item Listing / M4 Browse & Search)
-- Status enum strictly matches Design Doc: Available, Reserved, Rented, Sold
-- Listing type enum strictly matches Design Doc: Rent, Buy, Both
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `description` TEXT NOT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `item_condition` VARCHAR(50) NOT NULL,
    `rent_price_per_day` INT UNSIGNED NOT NULL DEFAULT 0,
    `buy_price` INT UNSIGNED NOT NULL DEFAULT 0,
    `listing_type` ENUM('Rent', 'Buy', 'Both') NOT NULL,
    `status` ENUM('Available', 'Reserved', 'Rented', 'Sold') NOT NULL DEFAULT 'Available',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_items_owner` (`owner_id`),
    KEY `idx_items_category_status` (`category_id`, `status`),
    KEY `idx_items_status_type` (`status`, `listing_type`),
    KEY `idx_items_name` (`name`),
    CONSTRAINT `fk_items_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_items_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_items_rent_price_nonneg` CHECK (`rent_price_per_day` >= 0),
    CONSTRAINT `chk_items_buy_price_nonneg` CHECK (`buy_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. rental_requests (M5 Rental)
-- Status enum strictly matches Design Doc:
-- Requested, Accepted, AwaitingHandover, Rented, Returned, Rejected, Cancelled
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rental_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id` INT UNSIGNED NOT NULL,
    `renter_id` INT UNSIGNED NOT NULL,
    `owner_id` INT UNSIGNED NOT NULL,
    `start_date` DATE NOT NULL,
    `return_date` DATE NOT NULL,
    `days` INT UNSIGNED NOT NULL,
    `cost` INT UNSIGNED NOT NULL,
    `status` ENUM(
        'Requested',
        'Accepted',
        'AwaitingHandover',
        'Rented',
        'Returned',
        'Rejected',
        'Cancelled'
    ) NOT NULL DEFAULT 'Requested',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rental_requests_item_dates` (`item_id`, `start_date`, `return_date`),
    KEY `idx_rental_requests_renter_status` (`renter_id`, `status`),
    KEY `idx_rental_requests_owner_status` (`owner_id`, `status`),
    CONSTRAINT `fk_rental_requests_item`
        FOREIGN KEY (`item_id`) REFERENCES `items` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rental_requests_renter`
        FOREIGN KEY (`renter_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rental_requests_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_rental_requests_days_pos` CHECK (`days` > 0),
    CONSTRAINT `chk_rental_requests_cost_pos` CHECK (`cost` > 0),
    CONSTRAINT `chk_rental_requests_dates` CHECK (`return_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 5. handovers (M8 Handover)
-- Links physical campus meeting details and a unique 6-character code to a
-- Rental (rental_requests.id) or Purchase (purchases.id).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `handovers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ref_type` ENUM('Rental', 'Purchase') NOT NULL,
    `ref_id` INT UNSIGNED NOT NULL,
    `location` VARCHAR(120) NOT NULL,
    `handover_date` DATE NOT NULL,
    `handover_time` TIME NOT NULL,
    `code` CHAR(6) NOT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `verified_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_handovers_code` (`code`),
    UNIQUE KEY `uq_handovers_ref` (`ref_type`, `ref_id`),
    KEY `idx_handovers_date` (`handover_date`),
    KEY `idx_handovers_verified_by` (`verified_by`),
    CONSTRAINT `fk_handovers_verified_by`
        FOREIGN KEY (`verified_by`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_handovers_code_len` CHECK (CHAR_LENGTH(`code`) = 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 6. rentals (M5 Rental — active/completed physical rental lifecycle record)
-- Created once a RentalRequest is accepted and handover is arranged.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rentals` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` INT UNSIGNED NOT NULL,
    `handover_id` INT UNSIGNED NULL DEFAULT NULL,
    `handed_over_at` DATETIME NULL DEFAULT NULL,
    `returned_at` DATETIME NULL DEFAULT NULL,
    `return_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rentals_request` (`request_id`),
    UNIQUE KEY `uq_rentals_handover` (`handover_id`),
    CONSTRAINT `fk_rentals_request`
        FOREIGN KEY (`request_id`) REFERENCES `rental_requests` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_rentals_handover`
        FOREIGN KEY (`handover_id`) REFERENCES `handovers` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 7. purchases (M6 Purchase)
-- Status enum strictly matches Design Doc:
-- Confirmed, AwaitingHandover, Completed, Cancelled
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `purchases` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `item_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `seller_id` INT UNSIGNED NOT NULL,
    `handover_id` INT UNSIGNED NULL DEFAULT NULL,
    `amount` INT UNSIGNED NOT NULL,
    `status` ENUM('Confirmed', 'AwaitingHandover', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Confirmed',
    `completed_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_purchases_handover` (`handover_id`),
    KEY `idx_purchases_item` (`item_id`),
    KEY `idx_purchases_buyer_status` (`buyer_id`, `status`),
    KEY `idx_purchases_seller_status` (`seller_id`, `status`),
    CONSTRAINT `fk_purchases_item`
        FOREIGN KEY (`item_id`) REFERENCES `items` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_purchases_buyer`
        FOREIGN KEY (`buyer_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_purchases_seller`
        FOREIGN KEY (`seller_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_purchases_handover`
        FOREIGN KEY (`handover_id`) REFERENCES `handovers` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_purchases_amount_pos` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 8. coin_transactions (M7 Coin Management — Immutable Audit Ledger)
-- txn_type strictly matches Design Doc:
-- Signup, Hold, Release, Refund, BuyDebit, BuyCredit
-- ref_type strictly matches Design Doc: Rental, Purchase (NULL only for Signup)
-- amount is SIGNED: positive = credit, negative = debit
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `coin_transactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` INT UNSIGNED NOT NULL,
    `amount` INT NOT NULL,
    `txn_type` ENUM('Signup', 'Hold', 'Release', 'Refund', 'BuyDebit', 'BuyCredit') NOT NULL,
    `ref_type` ENUM('Rental', 'Purchase') NULL DEFAULT NULL,
    `ref_id` INT UNSIGNED NULL DEFAULT NULL,
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_coin_idempotency` (`student_id`, `txn_type`, `ref_type`, `ref_id`),
    KEY `idx_coin_student_created` (`student_id`, `created_at`, `id`),
    KEY `idx_coin_student_type` (`student_id`, `txn_type`),
    KEY `idx_coin_ref` (`ref_type`, `ref_id`),
    CONSTRAINT `fk_coin_transactions_student`
        FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_coin_amount_nonzero` CHECK (`amount` <> 0),
    CONSTRAINT `chk_coin_sign_by_type` CHECK (
        (`txn_type` = 'Signup'    AND `amount` > 0 AND `ref_type` IS NULL       AND `ref_id` IS NULL) OR
        (`txn_type` = 'Hold'      AND `amount` < 0 AND `ref_type` IS NOT NULL   AND `ref_id` IS NOT NULL) OR
        (`txn_type` = 'Release'   AND `amount` > 0 AND `ref_type` IS NOT NULL   AND `ref_id` IS NOT NULL) OR
        (`txn_type` = 'BuyDebit'  AND `amount` < 0 AND `ref_type` = 'Purchase'  AND `ref_id` IS NOT NULL) OR
        (`txn_type` = 'BuyCredit' AND `amount` > 0 AND `ref_type` = 'Purchase'  AND `ref_id` IS NOT NULL) OR
        (`txn_type` = 'Refund'    AND `amount` <> 0 AND `ref_type` IS NOT NULL  AND `ref_id` IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 9. notifications (M10 Common Utilities — In-app Notifications)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` INT UNSIGNED NOT NULL,
    `message` VARCHAR(500) NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_student_read` (`student_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_student`
        FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Integrity & immutability triggers (MySQL 8.0+ & MariaDB 10.4+ compatible)
-- -----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS `trg_rental_requests_no_self_insert`;
DROP TRIGGER IF EXISTS `trg_rental_requests_no_self_update`;
DROP TRIGGER IF EXISTS `trg_purchases_no_self_insert`;
DROP TRIGGER IF EXISTS `trg_purchases_no_self_update`;
DROP TRIGGER IF EXISTS `trg_coin_transactions_signup_once`;
DROP TRIGGER IF EXISTS `trg_coin_transactions_no_update`;
DROP TRIGGER IF EXISTS `trg_coin_transactions_no_delete`;

DELIMITER $$

CREATE TRIGGER `trg_rental_requests_no_self_insert`
BEFORE INSERT ON `rental_requests`
FOR EACH ROW
BEGIN
    IF NEW.renter_id = NEW.owner_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A student cannot rent their own item';
    END IF;
END$$

CREATE TRIGGER `trg_rental_requests_no_self_update`
BEFORE UPDATE ON `rental_requests`
FOR EACH ROW
BEGIN
    IF NEW.renter_id = NEW.owner_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A student cannot rent their own item';
    END IF;
END$$

CREATE TRIGGER `trg_purchases_no_self_insert`
BEFORE INSERT ON `purchases`
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A student cannot purchase their own item';
    END IF;
END$$

CREATE TRIGGER `trg_purchases_no_self_update`
BEFORE UPDATE ON `purchases`
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A student cannot purchase their own item';
    END IF;
END$$

CREATE TRIGGER `trg_coin_transactions_signup_once`
BEFORE INSERT ON `coin_transactions`
FOR EACH ROW
BEGIN
    IF NEW.txn_type = 'Signup' AND EXISTS (
        SELECT 1
        FROM `coin_transactions`
        WHERE `student_id` = NEW.student_id
          AND `txn_type` = 'Signup'
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Initial Signup coin grant has already been issued for this student';
    END IF;
END$$

CREATE TRIGGER `trg_coin_transactions_no_update`
BEFORE UPDATE ON `coin_transactions`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'coin_transactions ledger is immutable and cannot be updated';
END$$

CREATE TRIGGER `trg_coin_transactions_no_delete`
BEFORE DELETE ON `coin_transactions`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'coin_transactions ledger is immutable and cannot be deleted';
END$$

DELIMITER ;

-- -----------------------------------------------------------------------------
-- Seed reference item categories only (no fake users, balances, or txns)
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO `categories` (`name`) VALUES
    ('Textbooks & Books'),
    ('Calculators & Electronics'),
    ('Lab Equipment'),
    ('Notes & Study Material'),
    ('Stationery & Drafting Tools'),
    ('Hostel Essentials'),
    ('Sports & Fitness'),
    ('Accessories & Other');
