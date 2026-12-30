<?php

namespace App\Filament\Member\Resources\Events\Pages;

use App\Filament\Member\Resources\Events\EventResource;
use App\Filament\Member\Resources\Events\Tables\EventsTable;
use App\Support\EventMonth;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Livewire\Attributes\Url;

/**
 * The same events as a list, as cards or on a calendar. The last view a
 * member picked is remembered while they are signed in.
 */
class ListEvents extends ListRecords
{
    private const VIEW_SESSION_KEY = 'member.events.view';

    protected static string $resource = EventResource::class;

    /** The calendar's month, such as 2027-01. Null is the current month. */
    #[Url(history: true)]
    public ?string $month = null;

    public function table(Table $table): Table
    {
        return match ($this->activeTab) {
            'cards' => EventsTable::cards($table),
            'calendar' => EventsTable::calendar($table, fn (): EventMonth => EventMonth::for($this->month, auth()->user())),
            default => EventsTable::list($table),
        };
    }

    /**
     * None, or the trail would end in "List" on every view.
     *
     * @return array<string>
     */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /**
     * @return array<string, Tab>
     */
    #[Unexposed]
    public function getTabs(): array
    {
        return [
            'list' => Tab::make()->icon(Heroicon::OutlinedListBullet),
            'cards' => Tab::make()->icon(Heroicon::OutlinedSquares2x2),
            'calendar' => Tab::make()->icon(Heroicon::OutlinedCalendarDays),
        ];
    }

    #[Unexposed]
    public function getDefaultActiveTab(): string
    {
        return session(self::VIEW_SESSION_KEY, 'list');
    }

    #[Unexposed]
    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        session([self::VIEW_SESSION_KEY => $this->activeTab]);

        // The table was built before this ran, for the old view.
        $this->bootedInteractsWithTable();
    }
}
