<?php

namespace App\Enums;

enum AccountsStatus: string
{
    case Clear = 'clear';
    case DuesFollowUp = 'dues_follow_up';
    case PaymentHold = 'payment_hold';

    public function label(): string
    {
        return match ($this) {
            self::Clear => 'Clear',
            self::DuesFollowUp => 'Dues Follow Up',
            self::PaymentHold => 'Payment Hold',
        };
    }
}
