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

    // Base URL: empty under PHP built-in server (-t public), '/campusrent/public' under XAMPP Apache
    'base_url' => rtrim(
        getenv('CAMPUSRENT_BASE_URL') !== false
            ? (string) getenv('CAMPUSRENT_BASE_URL')
            : (PHP_SAPI === 'cli-server' ? '' : '/campusrent/public'),
        '/'
    ),
    // Marketplace (Member 2: M3 Item Listing / M4 Browse & Search)
'marketplace_page_size' => 12,
'marketplace_image_max_bytes' => 2 * 1024 * 1024,
'marketplace_upload_dir' => 'uploads/items',
'marketplace_conditions' => ['New', 'Like New', 'Good', 'Fair'],
'marketplace_max_price' => 100000,

// Integration routes for Member 3 (M5 Rental / M6 Purchase)
'rental_request_route' => 'rentals.php?action=create&item_id=',
'purchase_route' => 'purchases.php?action=buy',

// Cambridge Institute of Technology eligibility rules (configurable via .env)
'cit_email_domain' => 'cambridge.edu.in',
'cit_allowed_branches' => ['CSE', 'ISE', 'ECE', 'AIML', 'AIDS', 'ME', 'CV'],
'course_duration_years' => (int) (getenv('CAMPUSRENT_COURSE_DURATION_YEARS') ?: 4),
'min_eligible_graduation_year' => (int) (getenv('CAMPUSRENT_MIN_GRAD_YEAR') ?: 2027),
];
