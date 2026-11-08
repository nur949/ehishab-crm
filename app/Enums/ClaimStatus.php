<?php

namespace App\Enums;

enum ClaimStatus: string
{
    use HasOptions;

    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Waiting approval',
            self::Approved => 'Approved, not paid',
            self::Rejected => 'Rejected',
            self::Paid => 'Paid',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Submitted => 'warn',
            self::Approved => 'info',
            self::Rejected => 'bad',
            self::Paid => 'ok',
        };
    }
}
