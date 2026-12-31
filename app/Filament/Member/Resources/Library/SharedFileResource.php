<?php

namespace App\Filament\Member\Resources\Library;

use App\Filament\Forms\ResourceFields;
use App\Filament\Member\Resources\Library\Pages\CreateSharedFile;
use App\Filament\Member\Resources\Library\Pages\ListSharedFiles;
use App\Models\LibraryItem;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The file drop: what the signed-in member has shared with the library.
 * Ownership is enforced by the query, so other members' items are never
 * reachable.
 */
class SharedFileResource extends Resource
{
    protected static ?string $model = LibraryItem::class;

    protected static ?string $slug = 'shared-files';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $navigationLabel = 'Share files and links';

    protected static ?string $modelLabel = 'file or link';

    protected static ?string $pluralModelLabel = 'files and links I shared';

    protected static bool $shouldSkipAuthorization = true;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereBelongsTo(auth()->user(), 'submitter')->with(['media', 'group']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(ResourceFields::make());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('title')
                    ->wrap()
                    ->description(fn (LibraryItem $record): string => $record->sourceLabel()),
                TextColumn::make('category')
                    ->badge(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (LibraryItem $record): string => match (true) {
                        ! $record->isApproved() => 'Waiting for review',
                        (bool) $record->group?->is_private => "In {$record->group->name}",
                        default => 'In the library',
                    })
                    ->color(fn (LibraryItem $record): string => $record->isApproved() ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('open')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (LibraryItem $record): string => $record->openUrl())
                    ->openUrlInNewTab(),
                DeleteAction::make('withdraw')
                    ->label('Withdraw')
                    ->modalHeading('Withdraw this item?')
                    ->visible(fn (LibraryItem $record): bool => ! $record->isApproved()),
            ])
            ->emptyStateHeading('Nothing shared yet')
            ->emptyStateDescription('Share your slides, a reference PDF or a useful link. A community manager checks it before it appears in the library.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSharedFiles::route('/'),
            'create' => CreateSharedFile::route('/create'),
        ];
    }
}
