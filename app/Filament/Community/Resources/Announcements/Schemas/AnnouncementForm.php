<?php

namespace App\Filament\Community\Resources\Announcements\Schemas;

use App\Enums\AnnouncementType;
use App\Enums\NotificationTopic;
use App\Models\Announcement;
use App\Models\User;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class AnnouncementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, Get $get, ?string $state) => blank($get('slug')) ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')
                    ->required()
                    ->unique(ignoreRecord: true),
                Textarea::make('summary')
                    ->columnSpanFull(),
                RichEditor::make('body')
                    ->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('cover')
                    ->collection('cover')
                    ->image()
                    ->columnSpanFull(),
                Select::make('type')
                    ->options(AnnouncementType::class)
                    ->required(),
                Toggle::make('is_public')
                    ->label('Public')
                    ->default(true)
                    ->helperText('Off for members-only news.'),
                DateTimePicker::make('published_at')
                    ->seconds(false)
                    ->helperText('Empty = draft.'),
                Toggle::make('email_members')
                    ->label('Email this to members')
                    ->disabled(fn (?Announcement $record): bool => $record?->emailed_at !== null)
                    ->helperText(fn (?Announcement $record): string => $record?->emailed_at
                        ? 'Emailed on '.$record->emailed_at->format('M j, Y g:i A').'. Each item is emailed once.'
                        : self::audience()),
                Hidden::make('author_id')
                    ->default(fn (): ?int => auth()->id()),
            ]);
    }

    private static function audience(): string
    {
        $count = User::query()->reachable()->get()
            ->filter(fn (User $user): bool => $user->wantsEmailAbout(NotificationTopic::News))
            ->count();

        return "Goes to {$count} ".Str::plural('person', $count).' within a few minutes of being published. It cannot be called back. Use "Send me a preview" first.';
    }
}
