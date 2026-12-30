<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Why something a member wrote is waiting for an organizer.
 */
enum CaseReason: string implements HasColor, HasLabel
{
    /** Hidden until someone approves it. */
    case FirstPost = 'first_post';

    /** Still shown until someone decides. */
    case Reported = 'reported';

    public function getLabel(): string
    {
        return match ($this) {
            self::FirstPost => 'First post',
            self::Reported => 'Reported',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::FirstPost => 'info',
            self::Reported => 'danger',
        };
    }
}
