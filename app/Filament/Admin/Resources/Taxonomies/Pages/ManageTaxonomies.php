<?php

namespace App\Filament\Admin\Resources\Taxonomies\Pages;

use App\Filament\Admin\Resources\Taxonomies\TaxonomyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaxonomies extends ManageRecords
{
    protected static string $resource = TaxonomyResource::class;

    protected ?string $subheading = 'The lists your community sorts members and events by. Community managers keep the terms in each one in the Community panel.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
