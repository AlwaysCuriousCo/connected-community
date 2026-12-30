<?php

namespace App\Enums;

/**
 * How this community decides who is a member (config: community.membership).
 */
enum MembershipMode: string
{
    /** Members hold an active membership record. */
    case Paid = 'paid';

    /** Every verified account is a member; dues, plans and finance are off. */
    case Account = 'account';

    /** Falls back to the stricter mode, so a typo never opens members-only events. */
    public static function current(): self
    {
        return self::tryFrom((string) config('community.membership')) ?? self::Paid;
    }

    public static function chargesDues(): bool
    {
        return self::current() === self::Paid;
    }
}
