<?php

namespace App\Filament\Community\Resources\Moderation\Pages;

use App\Filament\Community\Resources\Moderation\ModerationResource;
use Filament\Resources\Pages\ListRecords;

class ListModerationCases extends ListRecords
{
    protected static string $resource = ModerationResource::class;
}
