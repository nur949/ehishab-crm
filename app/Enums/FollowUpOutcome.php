<?php

namespace App\Enums;

enum FollowUpOutcome: string
{
    use HasOptions;

    case Reached = 'reached';
    case CallBack = 'call_back';
    case NoAnswer = 'no_answer';
    case PhoneOff = 'phone_off';
    case Busy = 'busy';
    case NotInterested = 'not_interested';

    public function label(): string
    {
        return match ($this) {
            self::Reached => 'Talked to client',
            self::CallBack => 'Asked to call back',
            self::NoAnswer => 'No answer',
            self::PhoneOff => 'Phone off',
            self::Busy => 'Busy or cut the call',
            self::NotInterested => 'Not interested',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Reached => 'ok',
            self::CallBack => 'info',
            self::NotInterested => 'bad',
            default => 'warn',
        };
    }
}
