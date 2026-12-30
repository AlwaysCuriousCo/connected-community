<?php

namespace App\Filament\Member\Resources\Events\Tables;

use App\Enums\TaxonomySubject;
use App\Filament\Member\Resources\Events\Actions\RegisterAction;
use App\Filament\Member\Resources\Events\Actions\ViewEventAction;
use App\Filament\Member\Resources\Events\EventResource;
use App\Filament\Tables\TaxonomyTable;
use App\Models\Event;
use App\States\Registration\Attended;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use App\Support\EventMonth;
use App\Support\EventTimes;
use Closure;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Three layouts of the member panel's events, with the same search and
 * filters. Search covers titles and categories only, so it cannot be used to
 * guess details the viewer may not see.
 */
class EventsTable
{
    public static function list(Table $table): Table
    {
        return self::upcoming($table)
            ->stackedOnMobile()
            ->columns([
                self::title()
                    ->label('Event')
                    ->description(fn (Event $record): ?string => self::summary($record)),
                self::when(),
                self::location(),
                ...TaxonomyTable::columns(TaxonomySubject::Events),
                self::price(),
            ])
            ->recordActions([
                RegisterAction::make()->iconButton(),
                ViewEventAction::status(),
                self::details(),
            ])
            ->recordActionsColumnLabel('Register');
    }

    public static function cards(Table $table): Table
    {
        return self::upcoming($table)
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->paginated([12, 24, 48])
            ->columns([
                Stack::make([
                    View::make('filament.member.events.cover'),
                    ...TaxonomyTable::columns(TaxonomySubject::Events),
                    self::title(),
                    self::when()
                        ->icon(Heroicon::OutlinedClock),
                    self::location()
                        ->icon(Heroicon::OutlinedMapPin),
                    self::price(),
                    self::status(),
                ])->space(2),
            ])
            ->recordActions([
                RegisterAction::make()->button()->size(Size::Small),
                self::details(),
            ]);
    }

    /**
     * @param  Closure(): EventMonth  $month
     */
    public static function calendar(Table $table, Closure $month): Table
    {
        $calendar = fn (Table $table) => view('filament.member.events.calendar', [
            'month' => $month(),
            'events' => $table->getRecords(),
        ]);

        return self::base($table)
            ->modifyQueryUsing(fn (Builder $query) => $month()->constrain($query))
            ->paginated(false)
            ->columns([
                self::title(),
                ...TaxonomyTable::columns(TaxonomySubject::Events),
            ])
            ->recordActions([self::details()])
            ->content($calendar)
            // A month without events is still a month to page through.
            ->emptyState($calendar);
    }

    private static function upcoming(Table $table): Table
    {
        return self::base($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->upcoming())
            ->emptyStateIcon(Heroicon::OutlinedCalendarDays)
            ->emptyStateHeading('No upcoming events')
            ->emptyStateDescription('New events show up here as soon as they are published.');
    }

    private static function base(Table $table): Table
    {
        return $table
            ->recordAction(ViewEventAction::NAME)
            ->filters(TaxonomyTable::filters(TaxonomySubject::Events), layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->searchPlaceholder('Search events');
    }

    /**
     * The popup a click on the event opens, so it needs no button of its own.
     */
    private static function details(): Action
    {
        return ViewEventAction::make()->extraAttributes(['class' => 'hidden']);
    }

    private static function title(): TextColumn
    {
        return TextColumn::make('title')
            ->weight(FontWeight::SemiBold)
            ->wrap()
            ->searchable();
    }

    private static function when(): TextColumn
    {
        return TextColumn::make('starts_at')
            ->label('When')
            ->state(fn (Event $record): string => EventTimes::for($record, auth()->user())->short());
    }

    private static function location(): TextColumn
    {
        return TextColumn::make('location')
            ->color('gray')
            ->wrap()
            ->state(fn (Event $record): ?string => match (true) {
                $record->location === null => null,
                $record->locationVisibleTo(auth()->user()) => $record->location->name,
                default => 'Shown to members',
            });
    }

    private static function price(): TextColumn
    {
        return TextColumn::make('price')
            ->state(fn (Event $record): string => $record->priceLabel());
    }

    private static function status(): TextColumn
    {
        return TextColumn::make('status')
            ->badge()
            ->state(fn (Event $record): ?string => $record->isCancelled() ? 'Event cancelled' : EventResource::statusFor($record)?->label())
            ->color(fn (Event $record): string => $record->isCancelled() ? 'danger' : match (EventResource::statusFor($record)?->getValue()) {
                Confirmed::$name, Attended::$name => 'success',
                Waitlisted::$name, Maybe::$name => 'warning',
                default => 'gray',
            });
    }

    private static function summary(Event $event): ?string
    {
        $summary = $event->detailsVisibleTo(auth()->user()) ? $event->summary : null;

        return $event->isCancelled() ? trim("Cancelled. {$summary}") : $summary;
    }
}
