<?php

declare(strict_types=1);

namespace CampusRent\Enums;

enum ListingType: string
{
    case Rent = 'Rent';
    case Buy = 'Buy';
    case Both = 'Both';
}
