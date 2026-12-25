<?php

declare(strict_types=1);

namespace CampusRent\Enums;

enum ItemStatus: string
{
    case Available = 'Available';
    case Reserved = 'Reserved';
    case Rented = 'Rented';
    case Sold = 'Sold';
}
