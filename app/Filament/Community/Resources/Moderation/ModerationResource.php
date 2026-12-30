<?php

namespace App\Filament\Community\Resources\Moderation;

use App\Enums\Feature;
use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Moderation\Pages\ListModerationCases;
use App\Models\ModerationCase;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * What members wrote that an organizer should look at.
 */
class ModerationResource extends Resource
{
    use ForCommunityManagers {
        canAccess as private isForCommunityManagers;
    }

    protected static ?string $model = ModerationCase::class;

    protected static ?string $slug = 'review';

    protected static ?string $modelLabel = 'post to review';

    protected static ?string $pluralModelLabel = 'posts to review';

    protected static ?string $navigationLabel = 'Review posts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    public static function canAccess(): bool
    {
        return Feature::Conversations->enabled() && static::isForCommunityManagers();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = ModerationCase::query()->open()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Waiting for review';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['subject.author', 'reporter']))
            ->defaultSort('id')
            ->columns([
                TextColumn::make('excerpt')
                    ->label('What they wrote')
                    ->wrap()
                    ->limit(300)
                    ->description(fn (ModerationCase $record): string => ($record->subject?->author->name ?? 'A former member').', '.$record->created_at->diffForHumans()),
                TextColumn::make('reason')
                    ->label('Why')
                    ->badge()
                    ->description(fn (ModerationCase $record): ?string => $record->reporter
                        ? "By {$record->reporter->name}".($record->note ? ": {$record->note}" : '')
                        : null)
                    ->wrap(),
            ])
            ->filters([
                TernaryFilter::make('resolved_at')
                    ->label('Status')
                    ->nullable()
                    ->placeholder('All')
                    ->trueLabel('Done')
                    ->falseLabel('Waiting')
                    ->default(false),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(fn (ModerationCase $record): string => $record->subject?->isHidden() ? 'Show it' : 'Keep it')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (ModerationCase $record): bool => $record->resolved_at === null || (bool) $record->subject?->isHidden())
                    ->action(fn (ModerationCase $record) => $record->subject?->approve(self::reviewer()))
                    ->successNotificationTitle('Everyone in the conversation can see it'),
                Action::make('hide')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->visible(fn (ModerationCase $record): bool => $record->resolved_at === null || ! $record->subject?->isHidden())
                    ->action(fn (ModerationCase $record) => $record->subject?->hide(self::reviewer()))
                    ->successNotificationTitle('Hidden from everyone but the person who wrote it'),
                Action::make('open')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    // A private message can be reported, but its conversation stays closed to organizers.
                    ->visible(fn (ModerationCase $record): bool => (bool) $record->subject?->moderatedBy(self::reviewer()))
                    ->url(fn (ModerationCase $record): ?string => $record->subject?->url())
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('Nothing to review')
            ->emptyStateDescription('First posts from new people and anything members report show up here.');
    }

    private static function reviewer(): User
    {
        return auth()->user();
    }

    public static function getPages(): array
    {
        return ['index' => ListModerationCases::route('/')];
    }
}
