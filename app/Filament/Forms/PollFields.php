<?php

namespace App\Filament\Forms;

use App\Enums\Feature;
use App\Models\Poll;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

/**
 * A poll in the form of a model that uses HasPoll.
 */
final class PollFields
{
    public static function section(): Section
    {
        $isAsked = fn (Get $get): bool => filled($get('poll_question'));

        return Section::make('Poll')
            ->description('Ask one question. Members answer with a tap.')
            ->visible(fn (): bool => Feature::Polls->enabled())
            ->collapsed(fn (?Model $record): bool => $record?->poll === null)
            ->schema([
                TextInput::make('poll_question')
                    ->label('Question')
                    ->placeholder('Which Saturday suits a shop tour?')
                    ->helperText('Leave it empty for no poll. Emptying it later removes the poll and its votes.')
                    ->maxLength(200)
                    ->live(onBlur: true)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (TextInput $component, ?Model $record) => $component->state($record?->poll?->question)),
                Textarea::make('poll_answers')
                    ->label('Answers, one on each line')
                    ->helperText('Two to '.Poll::MAX_ANSWERS.'. Changing the words of an answer removes its votes.')
                    ->rows(4)
                    ->required($isAsked)
                    ->visible($isAsked)
                    ->rule(self::enoughAnswers())
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Textarea $component, ?Model $record) => $component->state($record?->poll?->answers->pluck('label')->implode("\n"))),
                Toggle::make('poll_multiple')
                    ->label('People can pick several')
                    ->visible($isAsked)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Toggle $component, ?Model $record) => $component->state((bool) $record?->poll?->is_multiple)),
                Toggle::make('poll_anonymous')
                    ->label('Do not show who picked what')
                    ->helperText('Cannot be undone once people have answered.')
                    ->visible($isAsked)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Toggle $component, ?Model $record) => $component->state((bool) $record?->poll?->is_anonymous)),
                DateTimePicker::make('poll_closes_at')
                    ->label('Closes at')
                    ->helperText('Empty means it stays open.')
                    ->seconds(false)
                    ->visible($isAsked)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (DateTimePicker $component, ?Model $record) => $component->state($record?->poll?->closes_at?->toDateTimeString())),
            ])
            ->saveRelationshipsUsing(function (Model $record, Get $get): void {
                $record->setPoll(
                    $get('poll_question'),
                    (string) $get('poll_answers'),
                    (bool) $get('poll_multiple'),
                    (bool) $get('poll_anonymous'),
                    ($closes = $get('poll_closes_at')) ? CarbonImmutable::parse($closes) : null,
                );
            });
    }

    public static function enoughAnswers(): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            $count = collect(explode("\n", (string) $value))->map(trim(...))->filter()->unique()->count();

            if ($count < 2 || $count > Poll::MAX_ANSWERS) {
                $fail('Write two to '.Poll::MAX_ANSWERS.' different answers, one on each line.');
            }
        };
    }
}
