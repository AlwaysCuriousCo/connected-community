<?php

namespace App\Filament\Community\Resources\Announcements;

use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Community\Resources\Announcements\Pages\EditAnnouncement;
use App\Filament\Community\Resources\Announcements\Pages\ListAnnouncements;
use App\Filament\Community\Resources\Announcements\Schemas\AnnouncementForm;
use App\Filament\Community\Resources\Announcements\Tables\AnnouncementsTable;
use App\Models\Announcement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class AnnouncementResource extends Resource
{
    use ForCommunityManagers;

    protected static ?string $model = Announcement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?string $navigationLabel = 'News and messages';

    protected static ?string $modelLabel = 'news item or message';

    protected static ?string $pluralModelLabel = 'news and messages';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return AnnouncementForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AnnouncementsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnnouncements::route('/'),
            'create' => CreateAnnouncement::route('/create'),
            'edit' => EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
