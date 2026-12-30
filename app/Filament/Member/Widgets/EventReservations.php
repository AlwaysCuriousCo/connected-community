<?php

namespace App\Filament\Member\Widgets;

use App\Filament\Member\Resources\Events\EventResource;
use App\Filament\Member\Resources\Registrations\RegistrationResource;
use App\Filament\Member\Resources\Registrations\Tables\RegistrationsTable;
use App\States\Registration\Cancelled;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * The next few events the signed-in member holds a seat or waitlist
 * spot for. Columns and actions are shared with "My registrations".
 */
class EventReservations extends TableWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['xl' => 2];

    public function table(Table $table): Table
    {
        return RegistrationsTable::configure($table)
            ->heading('My event reservations')
            ->query(fn (): Builder => RegistrationResource::getEloquentQuery()
                ->whereNotState('state', Cancelled::class)
                ->whereRelation('event', 'starts_at', '>=', now())
                ->limit(5))
            ->filters([])
            ->paginated(false)
            ->headerActions([
                Action::make('viewAll')
                    ->label('View all')
                    ->link()
                    ->url(RegistrationResource::getUrl()),
            ])
            ->emptyStateHeading('No upcoming reservations')
            ->emptyStateDescription('When you register for an event, it will show up here.')
            ->emptyStateActions([
                Action::make('browse')
                    ->label('Browse events')
                    ->button()
                    ->url(EventResource::getUrl()),
            ]);
    }
}
