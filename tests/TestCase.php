<?php

namespace Tests;

use App\Http\Middleware\EnsurePushEnabled;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Only PushGateTest cares about the notifications gate; a browser permission means nothing elsewhere.
        $this->withoutMiddleware(EnsurePushEnabled::class);

        // SQLite stores a date cast as "2026-10-31 00:00:00", which sorts after "2026-10-31", so a
        // month's whereBetween misses its last day here (not on MariaDB's date columns).
        if (today()->isLastOfMonth()) {
            $this->travelTo(now()->subDays(10));
        }
    }

    //
}
