<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Controllers\PurchaseController;
use CampusRent\Database\Database;
use CampusRent\Repositories\ItemRepository;
use CampusRent\Repositories\PurchaseRepository;
use CampusRent\Services\CoinService;
use CampusRent\Services\HandoverService;
use CampusRent\Services\PurchaseService;

$db = Database::getInstance();
$purchaseService = new PurchaseService(
    db: $db,
    purchases: new PurchaseRepository($db),
    items: new ItemRepository($db),
    coinService: new CoinService($db),
    handoverService: new HandoverService($db)
);

(new PurchaseController($purchaseService))->handle();
