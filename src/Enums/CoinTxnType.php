<?php

declare(strict_types=1);

namespace CampusRent\Enums;

enum CoinTxnType: string
{
    case Signup = 'Signup';
    case Hold = 'Hold';
    case Release = 'Release';
    case Refund = 'Refund';
    case BuyDebit = 'BuyDebit';
    case BuyCredit = 'BuyCredit';

    public function label(): string
    {
        return match ($this) {
            self::Signup => 'Initial Signup Grant',
            self::Hold => 'Rental Hold',
            self::Release => 'Rental Release',
            self::Refund => 'Refund',
            self::BuyDebit => 'Purchase Debit',
            self::BuyCredit => 'Purchase Credit',
        };
    }
}
