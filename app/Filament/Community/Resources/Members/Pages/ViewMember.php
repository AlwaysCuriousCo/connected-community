<?php

namespace App\Filament\Community\Resources\Members\Pages;

use App\Filament\Community\Resources\Members\MemberResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMember extends ViewRecord
{
    protected static string $resource = MemberResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }
}
