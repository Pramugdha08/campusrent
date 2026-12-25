<?php

declare(strict_types=1);

namespace CampusRent\Enums;

enum RentalStatus: string
{
    case Requested = 'Requested';
    case Accepted = 'Accepted';
    case AwaitingHandover = 'AwaitingHandover';
    case Rented = 'Rented';
    case Returned = 'Returned';
    case Rejected = 'Rejected';
    case Cancelled = 'Cancelled';
}
