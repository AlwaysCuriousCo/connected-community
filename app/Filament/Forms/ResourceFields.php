<?php

namespace App\Filament\Forms;

use App\Enums\Feature;
use App\Enums\ResourceCategory;
use App\Enums\ResourceType;
use App\Models\Event;
use App\Models\Group;
use App\Models\LibraryItem;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one form for library items, shared by the member file drop and
 * the community panel.
 */
final class ResourceFields
{
    /**
     * @return array<int, Component>
     */
    public static function make(): array
    {
        $isLink = fn (Get $get): bool => self::type($get('type')) === ResourceType::Link;
        $isFile = fn (Get $get): bool => self::type($get('type')) === ResourceType::File;

        return [
            Radio::make('type')
                ->label('What are you sharing?')
                ->options(ResourceType::class)
                ->default(fn (): ResourceType => LibraryItem::acceptsFiles() ? ResourceType::File : ResourceType::Link)
                ->disableOptionWhen(fn (string $value): bool => $value === ResourceType::File->value && ! LibraryItem::acceptsFiles())
                ->required()
                ->inline()
                ->live()
                ->columnSpanFull(),
            SpatieMediaLibraryFileUpload::make('file')
                ->collection(LibraryItem::MEDIA_COLLECTION)
                ->disk(fn (): string => config('filesystems.resources') ?? 'local')
                ->visibility('private')
                ->acceptedFileTypes(LibraryItem::FILE_TYPES)
                ->maxSize(fn (): int => intdiv(config('media-library.max_file_size'), 1024))
                ->helperText(fn (): string => 'PDF, Word, PowerPoint, Excel or an image, up to '.intdiv(config('media-library.max_file_size'), 1024 * 1024).' MB.')
                ->visible($isFile)
                ->required()
                ->columnSpanFull(),
            TextInput::make('url')
                ->label('Link')
                ->placeholder('https://')
                ->helperText('For Google Drive, make sure the document is shared with anyone who has the link.')
                ->rule('url:http,https')
                ->maxLength(2048)
                ->visible($isLink)
                ->required()
                ->columnSpanFull(),
            TextInput::make('title')
                ->required()
                ->maxLength(255),
            Select::make('category')
                ->options(ResourceCategory::class)
                ->required(),
            Textarea::make('description')
                ->rows(3)
                ->maxLength(1000)
                ->columnSpanFull(),
            Select::make('event_id')
                ->label('Related event')
                ->relationship('event', 'title', fn (Builder $query) => $query->published()->latest('starts_at'))
                ->getOptionLabelFromRecordUsing(fn (Event $record): string => $record->title.' ('.$record->starts_at->format('M j, Y').')')
                ->searchable()
                ->preload()
                ->helperText('Optional. It will also show on that event\'s page.'),
            Select::make('group_id')
                ->label('Group')
                // Members share with groups they are in, community managers with any.
                ->relationship('group', 'name', fn (Builder $query) => $query
                    ->unless(auth()->user()->managesCommunity(), fn (Builder $query) => $query->whereHas('members', fn (Builder $query) => $query->whereKey(auth()->user())))
                    ->orderBy('name'))
                ->preload()
                ->searchable()
                ->live()
                ->visible(fn (): bool => Feature::Groups->enabled() && Group::query()->exists())
                ->helperText('Optional. It will show on the group\'s page, and for a private group nowhere else.'),
            Radio::make('is_public')
                ->label('Who can see it?')
                ->boolean('Everyone', 'Members only')
                ->default(false)
                ->visible(fn (Get $get): bool => ! Group::query()->whereKey($get('group_id'))->where('is_private', true)->exists())
                ->required(),
        ];
    }

    private static function type(ResourceType|string|null $state): ?ResourceType
    {
        return is_string($state) ? ResourceType::tryFrom($state) : $state;
    }
}
