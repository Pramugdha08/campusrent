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
    // Marketplace (Member 2: M3 Item Listing / M4 Browse & Search)
'marketplace_page_size' => 12,
'marketplace_image_max_bytes' => 2 * 1024 * 1024,
'marketplace_upload_dir' => 'uploads/items',
'marketplace_conditions' => ['New', 'Like New', 'Good', 'Fair'],
'marketplace_max_price' => 100000,

// Integration routes for Member 3 (M5 Rental / M6 Purchase)
'rental_request_route' => 'rentals.php?action=create&item_id=',
'purchase_route' => 'purchase.php?action=buy&item_id=',
];
