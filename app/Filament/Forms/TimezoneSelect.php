<?php

namespace App\Filament\Forms;

use DateTimeZone;
use Filament\Forms\Components\Select;

/**
 * A person's own time zone. Choosing the community's stores null, so they
 * keep following it if the community's ever changes.
 */
final class TimezoneSelect
{
    private const COMMON = [
        'America/New_York' => 'Eastern (New York)',
        'America/Chicago' => 'Central (Chicago)',
        'America/Denver' => 'Mountain (Denver)',
        'America/Phoenix' => 'Arizona (Phoenix)',
        'America/Los_Angeles' => 'Pacific (Los Angeles)',
        'America/Anchorage' => 'Alaska (Anchorage)',
        'Pacific/Honolulu' => 'Hawaii (Honolulu)',
    ];

    public static function make(): Select
    {
        return Select::make('timezone')
            ->label('Time zone')
            ->options(self::options())
            ->searchable()
            ->required()
            ->selectablePlaceholder(false)
            ->formatStateUsing(fn (?string $state): string => $state ?? config('app.timezone'))
            ->dehydrateStateUsing(fn (string $state): ?string => $state === config('app.timezone') ? null : $state)
            ->helperText('Event times on the site and in your emails are shown in this time zone.');
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function options(): array
    {
        $options = ['Common' => self::COMMON];

        // APP_TIMEZONE may be an alias PHP accepts but does not list, such as US/Eastern.
        foreach ([...DateTimeZone::listIdentifiers(), config('app.timezone')] as $timezone) {
            if (! isset(self::COMMON[$timezone])) {
                $region = str_contains($timezone, '/') ? strstr($timezone, '/', true) : 'Other';
                $options[$region][$timezone] = str_replace('_', ' ', $timezone);
            }
        }

        return $options;
    }
}
