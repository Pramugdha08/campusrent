<?php

declare(strict_types=1);

/**
 * CampusRent Application Configuration
 *
 * Shared configuration constants used across modules.
 * TBD-01: Initial coin balance is configurable here (SRS example: 250 coins).
 * Finalize with the team before production submission.
 */
return [
    'app_name' => 'CampusRent',
    'app_tagline' => 'Student Campus Rental & Marketplace',
    'timezone' => 'Asia/Kolkata',
    'env' => getenv('CAMPUSRENT_ENV') ?: 'development',

    // Coins (TBD-01: configurable signup grant; change here only)
    'initial_coin_balance' => (int) (getenv('CAMPUSRENT_INITIAL_COINS') ?: 250),
    'coin_history_page_size' => 15,

    // Handover
    'handover_code_length' => 6,
    // Excludes ambiguous characters: 0, O, 1, I
    'handover_code_alphabet' => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
    'handover_max_generation_attempts' => 20,

    // Session keys (aligned with Member 1 AuthService / M10 Session)
    'session_student_id_key' => 'student_id',
    'session_csrf_token_key' => 'csrf_token',
    'session_timeout_seconds' => (int) (getenv('CAMPUSRENT_SESSION_TIMEOUT') ?: 1800),

    // Base URL path for XAMPP (e.g. '/campusrent/public' or '' when using php -S -t public)
    'base_url' => rtrim((string) (getenv('CAMPUSRENT_BASE_URL') ?: ''), '/'),
];
