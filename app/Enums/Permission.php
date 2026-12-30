<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Extra rights an admin gives to one community manager at a time (Spatie
 * permission names). Admins have them all. Ask User::managesMembers() rather
 * than checking the permission, which counts only together with the role.
 */
enum Permission: string implements HasLabel
{
    case ManageMembers = 'manage_members';

    public function getLabel(): string
    {
        return match ($this) {
            self::ManageMembers => 'Add and suspend members',
        };
    }
}
