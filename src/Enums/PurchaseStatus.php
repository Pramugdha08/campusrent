<?php

declare(strict_types=1);

namespace CampusRent\Enums;

enum PurchaseStatus: string
{
    case Confirmed = 'Confirmed';
    case AwaitingHandover = 'AwaitingHandover';
    case Completed = 'Completed';
    case Cancelled = 'Cancelled';
}
