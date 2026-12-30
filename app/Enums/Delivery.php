<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How someone wants to hear about one kind of activity. The bell on the site
 * always has it; this is about email and their phone.
 */
enum Delivery: string implements HasLabel
{
    case RightAway = 'right_away';
    case Phone = 'phone';
    case Weekly = 'weekly';
    case Never = 'never';

    public function getLabel(): string
    {
        return match ($this) {
            self::RightAway => 'Email me right away',
            self::Phone => 'Only a notification on my phone',
            self::Weekly => 'In my weekly summary',
            self::Never => 'No email',
        };
    }
}
