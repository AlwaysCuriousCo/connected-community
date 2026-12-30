<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LocationLinkType: string implements HasLabel
{
    case Website = 'website';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case YouTube = 'youtube';
    case TikTok = 'tiktok';
    case LinkedIn = 'linkedin';
    case X = 'x';
    case Other = 'other';

    public function getLabel(): string
    {
        return $this === self::Other ? 'Other link' : ucfirst($this->name);
    }
}
