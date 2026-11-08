<?php

namespace App\Enums;

/** Full-time engineers cover the home districts and travel for big installs; freelancers work where they live. */
enum EngineerType: string
{
    use HasOptions;

    case FullTime = 'full_time';
    case Freelance = 'freelance';

    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Full-time',
            self::Freelance => 'Freelancer',
        };
    }
}
