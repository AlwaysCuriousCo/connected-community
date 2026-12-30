<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AnnouncementType: string implements HasLabel
{
    case News = 'news';
    case Newsletter = 'newsletter';
    case Message = 'message';

    public function getLabel(): string
    {
        return match ($this) {
            self::News => 'News',
            self::Newsletter => 'Newsletter',
            self::Message => 'Message',
        };
    }
}
