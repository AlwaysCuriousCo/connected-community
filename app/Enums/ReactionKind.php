<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The few things somebody can say with one tap. Words rather than emoji, so
 * each one means something to the person who gets it.
 */
enum ReactionKind: string implements HasLabel
{
    case NiceWork = 'nice_work';
    case Helpful = 'helpful';
    case WouldCome = 'would_come';

    public function getLabel(): string
    {
        return match ($this) {
            self::NiceWork => 'Nice work',
            self::Helpful => 'Helpful',
            self::WouldCome => "I'd come to this",
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NiceWork => 'hand-thumb-up',
            self::Helpful => 'light-bulb',
            self::WouldCome => 'calendar',
        };
    }
}
