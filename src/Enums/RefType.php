<?php

declare(strict_types=1);

namespace CampusRent\Enums;

enum RefType: string
{
    case Rental = 'Rental';
    case Purchase = 'Purchase';
}
