<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    use HasOptions;

    case Transport = 'transport';
    case Food = 'food';
    case Stay = 'stay';
    case Materials = 'materials';
    case Mobile = 'mobile';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Transport => 'Transport',
            self::Food => 'Lunch and food',
            self::Stay => 'Hotel or stay',
            self::Materials => 'Cable and materials',
            self::Mobile => 'Mobile and internet',
            self::Other => 'Other',
        };
    }
}
