-- =============================================================================
-- CampusRent Safe Migration — Remove Email OTP Table Only
-- Date: 2026-12-30
--
-- SAFE:
--   - Drops only the empty `email_otps` table (verified 0 rows).
--   - Keeps all `students` eligibility columns (branch, admission_year,
--     expected_graduation_year, is_verified, verified_at).
--   - Preserves all student records, coin balances, and coin_transactions.
-- =============================================================================

USE `campusrent`;

DROP TABLE IF EXISTS `email_otps`;
