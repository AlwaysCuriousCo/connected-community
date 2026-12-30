<?php

namespace App\Filament\Community\Resources\Library;

use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Library\Pages\CreateLibraryItem;
use App\Filament\Community\Resources\Library\Pages\EditLibraryItem;
use App\Filament\Community\Resources\Library\Pages\ListLibraryItems;
use App\Filament\Forms\ResourceFields;
use App\Models\LibraryItem;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The resources library and its review queue.
 */
class LibraryResource extends Resource
{
    use ForCommunityManagers;

    protected static ?string $model = LibraryItem::class;

    protected static ?string $slug = 'resources';

    protected static ?string $modelLabel = 'resource';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolderOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(ResourceFields::make());
    }

    public static function table(Table $table): Table
    {
        return LibraryTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = LibraryItem::pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Waiting for review';
    }

    public static function openAction(): Action
    {
        return Action::make('open')
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->url(fn (LibraryItem $record): string => $record->openUrl())
            ->openUrlInNewTab();
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(fn (LibraryItem $record): string => match (true) {
                (bool) $record->group?->is_private => "The people in {$record->group->name} will be able to see this.",
                $record->is_public => 'Everyone will be able to see this, including people who are not signed in.',
                default => 'Members will be able to see this.',
            })
            ->visible(fn (LibraryItem $record): bool => ! $record->isApproved())
            ->action(fn (LibraryItem $record) => $record->approve())
            ->successNotificationTitle('Added to the library');
    }

    public static function unpublishAction(): Action
    {
        return Action::make('unpublish')
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('gray')
            ->requiresConfirmation()
            ->visible(fn (LibraryItem $record): bool => $record->isApproved())
            ->action(fn (LibraryItem $record) => $record->unpublish())
            ->successNotificationTitle('Removed from the library');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLibraryItems::route('/'),
            'create' => CreateLibraryItem::route('/create'),
            'edit' => EditLibraryItem::route('/{record}/edit'),
        ];
    }
}
