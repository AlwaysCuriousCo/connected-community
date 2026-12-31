<?php

namespace App\Filament\Community\Resources\Groups\Pages;

use App\Filament\Community\Resources\Groups\GroupResource;
use App\Models\Group;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditGroup extends EditRecord
{
    protected static string $resource = GroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GroupResource::openAction(),
            Action::make('addPeople')
                ->label('Add people')
                ->icon(Heroicon::OutlinedUserPlus)
                ->modalDescription('They get an email that they are in the group. Everyone can leave again.')
                ->schema([
                    Select::make('users')
                        ->label('Members')
                        ->multiple()
                        ->searchable()
                        ->required()
                        ->options(fn (Group $record): array => User::query()->reachable()
                            ->whereNotIn('id', $record->members()->select('users.id'))
                            ->orderBy('name')->pluck('name', 'id')->all()),
                ])
                ->action(fn (Group $record, array $data) => User::query()->findMany($data['users'])->each(fn (User $user) => $record->welcomeIn($user)))
                ->successNotificationTitle('Added'),
            DeleteAction::make()
                ->modalDescription('This deletes the conversation with its photos. Events stay. Files of a private group go back to waiting for review.'),
        ];
    }
}
