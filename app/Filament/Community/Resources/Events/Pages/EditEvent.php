<?php

namespace App\Filament\Community\Resources\Events\Pages;

use App\Filament\Community\Resources\Events\EventResource;
use App\Models\Event;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cancelEvent')
                ->label('Cancel event')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (Event $record): bool => $record->isExpected())
                ->modalHeading('Cancel this event?')
                ->modalDescription(function (Event $record): string {
                    $people = $record->peopleExpectingIt()->count();

                    return ($people === 0 ? 'Nobody has signed up yet.' : "This emails {$people} ".Str::plural('person', $people).' who signed up.')
                        .' The page stays up and says the event is cancelled. This cannot be undone.';
                })
                ->modalSubmitActionLabel('Cancel the event')
                ->modalCancelActionLabel('Keep it')
                ->schema([
                    Textarea::make('note')
                        ->label('What should people know?')
                        ->placeholder('Woodcraft is closed for snow. We will find a new date.')
                        ->maxLength(1000),
                ])
                ->action(fn (Event $record, array $data) => $record->cancel($data['note']))
                ->successNotificationTitle('Event cancelled'),
            // Deleting tells nobody, so it is only offered when nobody is waiting for the event, also while it is unpublished.
            DeleteAction::make()
                ->visible(fn (Event $record): bool => $record->isCancelled() || $record->starts_at->isPast() || $record->peopleExpectingIt()->doesntExist()),
        ];
    }
}
