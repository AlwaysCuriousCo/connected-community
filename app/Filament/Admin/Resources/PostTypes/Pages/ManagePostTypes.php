<?php

namespace App\Filament\Admin\Resources\PostTypes\Pages;

use App\Filament\Admin\Resources\PostTypes\PostTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePostTypes extends ManageRecords
{
    protected static string $resource = PostTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
