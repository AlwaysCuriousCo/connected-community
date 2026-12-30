<?php

namespace App\Filament\Member\Pages;

use App\Filament\Pages\Dashboard as BaseDashboard;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

/**
 * The member's home: what they signed up for, what's new, and one
 * obvious way to edit their profile.
 */
class Dashboard extends BaseDashboard
{
    /**
     * @return array<string, int>
     */
    public function getColumns(): array
    {
        return ['default' => 1, 'xl' => 3];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editProfile')
                ->label('Edit my profile')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->url(Filament::getProfileUrl()),
        ];
    }
}
