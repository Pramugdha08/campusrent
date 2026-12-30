-- =============================================================================
-- CampusRent Additive Migration — CIT Institutional Email & OTP Verification
-- Date: 2026-12-30
--
-- SAFE & ADDITIVE:
--   - Does NOT drop, truncate, or delete any existing rows or tables.
--   - Existing accounts retain their coin_balance and coin_transactions.
--   - Existing accounts default to is_verified = 0 (must update email to an
--     eligible @cambridge.edu.in address and verify via OTP).
-- =============================================================================

USE `campusrent`;

ALTER TABLE `students`
    ADD COLUMN IF NOT EXISTS `branch` VARCHAR(10) NULL DEFAULT NULL AFTER `usn`,
    ADD COLUMN IF NOT EXISTS `admission_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `branch`,
    ADD COLUMN IF NOT EXISTS `expected_graduation_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `admission_year`,
    ADD COLUMN IF NOT EXISTS `is_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `coin_balance`,
    ADD COLUMN IF NOT EXISTS `verified_at` DATETIME NULL DEFAULT NULL AFTER `is_verified`;

CREATE TABLE IF NOT EXISTS `email_otps` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` INT UNSIGNED NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `otp_hash` VARCHAR(255) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_email_otps_student_active` (`student_id`, `used_at`, `expires_at`),
    KEY `idx_email_otps_student_created` (`student_id`, `created_at`),
    CONSTRAINT `fk_email_otps_student`
        FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
