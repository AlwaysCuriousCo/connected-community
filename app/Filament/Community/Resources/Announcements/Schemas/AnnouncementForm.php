<?php

namespace App\Filament\Community\Resources\Announcements\Schemas;

use App\Enums\AnnouncementType;
use App\Enums\NotificationTopic;
use App\Filament\Forms\PollFields;
use App\Models\Announcement;
use App\Models\User;
use App\Support\MemberLists;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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
                Section::make('Who is it for?')
                    ->columnSpanFull()
                    ->schema([
                        Radio::make('is_public')
                            ->hiddenLabel()
                            ->boolean('Everyone. It shows as news on the public site', 'Private. Only the members you choose see it')
                            ->default(true)
                            ->required()
                            ->live(),
                        Group::make([
                            Radio::make('everyone')
                                ->label('Which members?')
                                ->boolean('All members', 'Only certain lists or people')
                                ->default(true)
                                ->afterStateHydrated(fn (Radio $component, ?Announcement $record) => $record && $component->state((int) $record->lists->where('hidden', false)->isEmpty()))
                                ->dehydrated(false)
                                ->required()
                                ->live(),
                            ...self::listFields('to', 'Send to', hidden: false),
                            ...self::listFields('hidden', 'Hide from', hidden: true),
                        ])->visible(fn (Get $get): bool => self::isPrivate($get)),
                    ]),
                PollFields::section()->columnSpanFull(),
                DateTimePicker::make('published_at')
                    ->seconds(false)
                    ->helperText('Empty = draft.'),
                Toggle::make('email_members')
                    ->label('Email this to members')
                    ->disabled(fn (?Announcement $record): bool => $record?->emailed_at !== null)
                    ->helperText(fn (?Announcement $record, Get $get): string => $record?->emailed_at
                        ? 'Emailed on '.$record->emailed_at->format('M j, Y g:i A').'. Each item is emailed once.'
                        : self::reach($get)),
                Hidden::make('author_id')
                    ->default(fn (): ?int => auth()->id()),
            ]);
    }

    /**
     * Lists as checkboxes and people by name. Both end up in the same place.
     *
     * @return array<int, Field>
     */
    private static function listFields(string $name, string $label, bool $hidden): array
    {
        $visible = fn (Get $get): bool => $hidden || ! $get('everyone');
        $stored = fn (?Announcement $record): Collection => $record?->lists->where('hidden', $hidden)->pluck('list') ?? collect();

        return [
            CheckboxList::make("{$name}_lists")
                ->label($label)
                ->options(fn (?Announcement $record): array => MemberLists::options($stored($record)))
                ->columns(2)
                ->live()
                ->dehydrated(false)
                ->visible($visible)
                ->afterStateHydrated(fn (CheckboxList $component, ?Announcement $record) => $component
                    ->state($stored($record)->reject(fn (string $list): bool => Str::startsWith($list, 'user:'))->values()->all())),
            Select::make("{$name}_people")
                ->label("{$label} these people")
                ->multiple()
                ->searchable()
                ->live()
                ->dehydrated(false)
                ->visible($visible)
                ->requiredWithout($hidden ? [] : "{$name}_lists")
                ->validationMessages(['required_without' => 'Pick at least one list or person.'])
                ->getSearchResultsUsing(fn (string $search): array => User::query()->reachable()
                    ->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%"))
                    ->orderBy('name')->limit(20)->pluck('name', 'id')->all())
                ->getOptionLabelsUsing(fn (array $values): array => User::query()->whereKey($values)->pluck('name', 'id')->all())
                ->afterStateHydrated(fn (Select $component, ?Announcement $record) => $component
                    ->state($stored($record)->filter(fn (string $list): bool => Str::startsWith($list, 'user:'))->map(fn (string $list): int => (int) Str::after($list, 'user:'))->values()->all())),
        ];
    }

    /**
     * Store the lists after the item itself is saved. Called by both pages.
     *
     * @param  array<string, mixed>  $state
     */
    public static function saveLists(Announcement $announcement, array $state): void
    {
        [$to, $hidden] = self::chosen(fn (string $field): mixed => $state[$field] ?? null);

        $announcement->setLists($to, $hidden);
    }

    /**
     * @return array{list<string>, list<string>}
     */
    private static function chosen(callable $get): array
    {
        $keys = fn (string $name): array => [
            ...array_values((array) $get("{$name}_lists")),
            ...array_map(fn (int|string $id): string => "user:{$id}", array_values((array) $get("{$name}_people"))),
        ];

        return [$get('everyone') ? [] : $keys('to'), $keys('hidden')];
    }

    private static function isPrivate(Get $get): bool
    {
        return ! $get('is_public');
    }

    private static function reach(Get $get): string
    {
        $private = self::isPrivate($get);
        [$to, $hidden] = $private ? self::chosen($get) : [[], []];

        if ($private && ! $get('everyone') && $to === []) {
            return 'Pick who it goes to first.';
        }

        $topic = $private ? NotificationTopic::OrganizerMessages : NotificationTopic::News;
        $count = Announcement::audienceOf($to, $hidden)->get()
            ->filter(fn (User $user): bool => $user->wantsEmailAbout($topic))
            ->count();

        return "Goes to {$count} ".Str::plural('person', $count).' within a few minutes of being published. It cannot be called back. Use "Send me a preview" first.';
    }
}
