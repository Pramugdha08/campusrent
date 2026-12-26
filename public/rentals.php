<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Controllers\RentalController;
use CampusRent\Database\Database;
use CampusRent\Repositories\ItemRepository;
use CampusRent\Repositories\RentalRepository;
use CampusRent\Services\CoinService;
use CampusRent\Services\HandoverService;
use CampusRent\Services\RentalService;

$db = Database::getInstance();
$rentalService = new RentalService(
    db: $db,
    rentals: new RentalRepository($db),
    items: new ItemRepository($db),
    coinService: new CoinService($db),
    handoverService: new HandoverService($db)
);

(new RentalController($rentalService))->handle();
