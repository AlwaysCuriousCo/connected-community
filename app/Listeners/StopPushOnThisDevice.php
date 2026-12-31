<?php

namespace App\Listeners;

use App\Enums\Feature;
use App\Support\Impersonation;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cookie;

/**
 * After signing out, the next person on this device should not see what was
 * meant for the last one. The browser holds the subscription, so the next
 * page asks it to stop; see the push-sign-out view.
 */
class StopPushOnThisDevice
{
    public const COOKIE = 'push_signed_out';

    public function handle(Logout $event): void
    {
        if (Feature::PhoneNotifications->enabled() && ! Impersonation::isActive()) {
            Cookie::queue(self::COOKIE, '1', 60 * 24);
        }
    }
}
