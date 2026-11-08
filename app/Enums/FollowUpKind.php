<?php

namespace App\Enums;

enum FollowUpKind: string
{
    case Call = 'call';
    case Note = 'note';
    case System = 'system';
}
