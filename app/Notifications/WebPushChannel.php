<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\WebPush;
use Illuminate\Notifications\Notification;

use function Illuminate\Support\defer;

/** Wakes the person's browsers after the response, so nobody waits for a push service. */
class WebPushChannel
{
    public function send(User $user, Notification $notification): void
    {
        defer(fn () => WebPush::toUser($user));
    }
}
