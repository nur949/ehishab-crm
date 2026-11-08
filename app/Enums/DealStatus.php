<?php

namespace App\Enums;

enum DealStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case Installed = 'installed';
    case OnHold = 'on_hold';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Scheduled => 'Scheduled',
            self::InProgress => 'Installing',
            self::Installed => 'Installed',
            self::OnHold => 'On hold',
            self::Cancelled => 'Cancelled',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warn',
            self::Scheduled, self::InProgress => 'info',
            self::Installed => 'ok',
            self::OnHold => 'muted',
            self::Cancelled => 'bad',
        };
    }

    /** Icon beside the status in the status menu, so the colour is never the only cue. */
    public function icon(): string
    {
        return match ($this) {
            self::Pending => 'clock',
            self::Scheduled => 'calendar',
            self::InProgress => 'play',
            self::Installed => 'check-circle',
            self::OnHold => 'pause',
            self::Cancelled => 'x',
        };
    }

    /** Still waiting for an installation, so it belongs on the follow-up and install lists. */
    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Pending, self::Scheduled, self::InProgress, self::OnHold];
    }
}
