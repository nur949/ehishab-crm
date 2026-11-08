<?php

namespace App\Enums;

/** Where an engineer stands on an install they were given. */
enum AssignmentStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting to accept',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
            self::Withdrawn => 'Taken off',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warn',
            self::Accepted => 'ok',
            self::Declined => 'bad',
            self::Withdrawn => 'muted',
        };
    }
}
