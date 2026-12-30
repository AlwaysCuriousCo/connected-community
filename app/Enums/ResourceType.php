<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ResourceType: string implements HasLabel
{
    case File = 'file';
    case Link = 'link';

    public function getLabel(): string
    {
        return match ($this) {
            self::File => 'Upload a file',
            self::Link => 'Share a link',
        };
    }
}
