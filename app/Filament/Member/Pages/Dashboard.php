<?php

namespace App\Filament\Member\Pages;

use App\Filament\Member\Pages\Welcome as WelcomePage;
use App\Filament\Pages\Dashboard as BaseDashboard;
use App\Support\Welcome;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;

/**
 * The member's home: what they signed up for, what's new, and one
 * obvious way to edit their profile.
 */
class Dashboard extends BaseDashboard
{
    /** New members start with a few first steps, until they finish or skip them. */
    public function mount(): void
    {
        if (Welcome::isDue(auth()->user())) {
            $this->redirect(WelcomePage::getUrl());
        }
    }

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
