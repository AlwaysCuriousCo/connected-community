<?php

namespace App\Filament\Community\Resources\Members\Pages;

use App\Filament\Community\Resources\Members\MemberResource;
use App\Filament\Community\Resources\Members\Tables\MembersTable;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Livewire\Attributes\Session;

class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    #[Session]
    public bool $showsCards = true;

    public function table(Table $table): Table
    {
        return $this->showsCards ? MembersTable::cards($table) : MembersTable::list($table);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('switchView')
                ->label(fn (): string => $this->showsCards ? 'Show as list' : 'Show as cards')
                ->icon(fn (): Heroicon => $this->showsCards ? Heroicon::OutlinedListBullet : Heroicon::OutlinedSquares2x2)
                ->color('gray')
                ->action(function (): void {
                    $this->showsCards = ! $this->showsCards;

                    // The table was built before this ran, for the old view.
                    $this->bootedInteractsWithTable();
                }),
        ];
    }
}
