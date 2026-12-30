<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Controllers\HandoverController;
use CampusRent\Database\Database;
use CampusRent\Repositories\ItemRepository;
use CampusRent\Repositories\PurchaseRepository;
use CampusRent\Repositories\RentalRepository;
use CampusRent\Services\CoinService;
use CampusRent\Services\HandoverService;
use CampusRent\Services\PurchaseService;
use CampusRent\Services\RentalService;

$db = Database::getInstance();
$itemRepo = new ItemRepository($db);
$coinService = new CoinService($db);
$handoverService = new HandoverService($db);
$rentalService = new RentalService(
    db: $db,
    rentals: new RentalRepository($db),
    items: $itemRepo,
    coinService: $coinService,
    handoverService: $handoverService
);
$purchaseService = new PurchaseService(
    db: $db,
    purchases: new PurchaseRepository($db),
    items: $itemRepo,
    coinService: $coinService,
    handoverService: $handoverService
);

(new HandoverController(
    handoverService: $handoverService,
    rentalService: $rentalService,
    purchaseService: $purchaseService
))->handle();
