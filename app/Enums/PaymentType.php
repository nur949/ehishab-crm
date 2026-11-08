<?php

namespace App\Enums;

enum PaymentType: string
{
    use HasOptions;

    case Advance = 'advance';
    case Collection = 'collection';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Advance => 'Advance',
            self::Collection => 'Due collection',
            self::Maintenance => 'Maintenance charge',
        };
    }

    /**
     * What can be recorded: money toward the sale. Maintenance is only agreed
     * on the sale, never collected in this software; the case stays for old rows.
     *
     * @return list<self>
     */
    public static function recordable(): array
    {
        return [self::Advance, self::Collection];
    }

    /** Advance and due collections pay off the sale; maintenance is billed separately. */
    public function countsTowardSale(): bool
    {
        return $this !== self::Maintenance;
    }
}
