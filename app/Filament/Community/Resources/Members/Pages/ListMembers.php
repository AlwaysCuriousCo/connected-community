<?php

namespace App\Filament\Community\Resources\Members\Pages;

use App\Filament\Community\Resources\Members\Actions\AddMemberAction;
use App\Filament\Community\Resources\Members\MemberResource;
use App\Filament\Community\Resources\Members\Tables\MembersTable;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Someone just invited, or suspended, is not a member, so whoever may do
     * that needs a place to find them.
     */
    public function getTabs(): array
    {
        if (! MemberResource::managesMembers()) {
            return [];
        }

        return [
            'members' => Tab::make('Members')
                ->modifyQueryUsing(fn (Builder $query) => $query->members()),
            'others' => Tab::make('Not members')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->whereNull('suspended_at')
                    ->whereNotIn('id', User::query()->members()->select('id'))),
            'suspended' => Tab::make('Suspended')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('suspended_at')),
        ];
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
            AddMemberAction::make(),
        ];
    }
}
