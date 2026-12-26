<?php
declare(strict_types=1);
/**
 * CampusRent Application Configuration
 *
 * Shared configuration constants used across modules.
 * TBD-01: Initial coin balance is configurable here.
 */

return [
    'app_name' => 'CampusRent',
    'app_tagline' => 'Student Campus Rental & Marketplace',
    'timezone' => 'Asia/Kolkata',
    'env' => getenv('CAMPUSRENT_ENV') ?: 'development',

    // Coins
    'initial_coin_balance' => (int) (getenv('CAMPUSRENT_INITIAL_COINS') ?: 250),
    'coin_history_page_size' => 15,

    // Handover
    'handover_code_length' => 6,
    'handover_code_alphabet' => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
    'handover_max_generation_attempts' => 20,

    // Session keys
    'session_student_id_key' => 'student_id',
    'session_csrf_token_key' => 'csrf_token',
    'session_timeout_seconds' => (int) (getenv('CAMPUSRENT_SESSION_TIMEOUT') ?: 1800),

    // XAMPP base URL
    'base_url' => rtrim(
        (string) (getenv('CAMPUSRENT_BASE_URL') ?: '/campusrent/public'),
        '/'
    ),
];
