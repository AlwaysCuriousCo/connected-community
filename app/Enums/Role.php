<?php

namespace App\Enums;

use App\Support\Finance;

/**
 * Staff roles (Spatie permission role names). Members carry no role:
 * being signed in with a verified email is what makes someone a member.
 * Location managers have none either: they are attached to a location.
 */
enum Role: string
{
    case Admin = 'admin';
    case CommunityManager = 'community_manager';
    case Treasurer = 'treasurer';

    /**
     * Roles allowed into each staff panel. Admin gets into every panel that
     * is in use. Treasurers go wherever finance is; in the admin panel,
     * ForAdmins keeps the rest closed to them.
     *
     * @return array<string, list<self>>
     */
    public static function panels(): array
    {
        $finance = Finance::panel();

        return [
            'admin' => $finance === 'admin' ? [self::Admin, self::Treasurer] : [self::Admin],
            'community' => [self::Admin, self::CommunityManager],
            'finance' => $finance === 'finance' ? [self::Admin, self::Treasurer] : [],
        ];
    }
}
