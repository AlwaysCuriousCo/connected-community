<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\MembershipMode;

/**
 * Where plans and memberships are managed: in the admin panel, or in a
 * finance panel of their own when Feature::FinancePanel is on. Nowhere while
 * the community collects no dues.
 */
class Finance
{
    public static function panel(): ?string
    {
        if (! MembershipMode::chargesDues()) {
            return null;
        }

        return Feature::FinancePanel->enabled() ? 'finance' : 'admin';
    }
}
