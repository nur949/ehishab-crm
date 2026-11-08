<?php

namespace App\Enums;

trait HasOptions
{
    /** value => label, for selects and the admin config. */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }

    public static function labelFor(?string $value): string
    {
        return $value ? (self::tryFrom($value)?->label() ?? $value) : '';
    }
}
