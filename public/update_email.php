<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use CampusRent\Controllers\AuthController;

(new AuthController())->handleUpdateEmail();
