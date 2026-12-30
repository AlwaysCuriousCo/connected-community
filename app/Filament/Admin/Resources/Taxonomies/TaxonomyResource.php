<?php

namespace App\Filament\Admin\Resources\Taxonomies;

use App\Enums\TaxonomySubject;
use App\Filament\Admin\Concerns\ForAdmins;
use App\Filament\Admin\Resources\Taxonomies\Pages\ManageTaxonomies;
use App\Filament\Community\Pages\ManageTerms;
use App\Models\Taxonomy;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Which taxonomies this community has and how each one behaves. The terms
 * inside them are kept in the community panel; see ManageTerms.
 */
class TaxonomyResource extends Resource
{
    use ForAdmins;

    protected static ?string $model = Taxonomy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(50)
                    ->placeholder('Skills')
                    ->helperText('Used for menus and lists.')
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (string $operation, ?string $state, Get $get, Set $set): void {
                        if ($operation !== 'create') {
                            return;
                        }

                        if (blank($get('slug'))) {
                            $set('slug', Str::slug((string) $state));
                        }

                        if (blank($get('singular_name'))) {
                            $set('singular_name', Str::singular((string) $state));
                        }
                    }),
                TextInput::make('singular_name')
                    ->label('Name for one')
                    ->required()
                    ->maxLength(50)
                    ->placeholder('Skill')
                    ->helperText('Used for buttons, such as "New skill".'),
                Select::make('applies_to')
                    ->label('Sorts')
                    ->options(TaxonomySubject::class)
                    ->required()
                    ->live()
                    ->disabledOn('edit')
                    ->helperText(fn (Get $get): ?string => match (self::subject($get('applies_to'))) {
                        TaxonomySubject::Members => 'Members pick terms in their profile. They show in the member directory.',
                        TaxonomySubject::Events => 'Staff pick terms on each event. They show on the public events pages.',
                        null => null,
                    }),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(50)
                    ->regex('/^[a-z0-9]+([_-][a-z0-9]+)*$/')
                    ->validationMessages(['regex' => 'Use lowercase letters, numbers and single hyphens.'])
                    ->notIn(Taxonomy::RESERVED_SLUGS)
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit')
                    ->helperText('Used in links. It cannot be changed later.'),
                Toggle::make('multiple')
                    ->label('Allow more than one')
                    ->default(true)
                    ->rule(fn (?Taxonomy $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if (! $value && $record?->multiple && $record->hasSeveralTermsPerRecord()) {
                            $fail('Some '.Str::lower($record->applies_to->getLabel()).' already have more than one. Remove the extras first.');
                        }
                    }),
                Toggle::make('required')
                    ->label('Must be filled in'),
                Toggle::make('show_in_filters')
                    ->label('Offer as a filter')
                    ->default(true)
                    ->live(),
                Toggle::make('hide_empty')
                    ->label('Hide empty items')
                    ->visible(fn (Get $get): bool => (bool) $get('show_in_filters'))
                    ->helperText('Filters leave out items that would find nothing. Forms still list every item, so an unused one can be picked.'),
                Toggle::make('members_can_add')
                    ->label('Members can add missing ones')
                    ->visible(fn (Get $get): bool => self::subject($get('applies_to')) === TaxonomySubject::Members)
                    ->helperText('Community managers always can.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderedByPreference())
            ->reorderable('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->description(fn (Taxonomy $record): string => $record->slug)
                    ->searchable(),
                TextColumn::make('applies_to')
                    ->label('Sorts')
                    ->badge(),
                TextColumn::make('terms_count')
                    ->label('Terms')
                    ->counts('terms'),
                IconColumn::make('multiple')
                    ->label('More than one')
                    ->boolean(),
                IconColumn::make('required')
                    ->boolean(),
                IconColumn::make('show_in_filters')
                    ->label('Filter')
                    ->boolean(),
                IconColumn::make('hide_empty')
                    ->label('Hides empty')
                    ->boolean(),
                IconColumn::make('members_can_add')
                    ->label('Members can add')
                    ->boolean(),
            ])
            ->recordActions([
                Action::make('terms')
                    ->label('Manage terms')
                    ->icon(Heroicon::OutlinedListBullet)
                    ->url(fn (Taxonomy $record): string => ManageTerms::getUrl(['taxonomy' => $record], panel: 'community')),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make()
                        ->modalDescription(function (Taxonomy $record): string {
                            $used = $record->usageCount();
                            $subject = Str::lower($record->applies_to->getLabel());

                            return "This removes the taxonomy and all its terms, and takes them off {$used} ".($used === 1 ? Str::singular($subject) : $subject).'. It cannot be undone.';
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTaxonomies::route('/'),
        ];
    }

    private static function subject(TaxonomySubject|string|null $state): ?TaxonomySubject
    {
        return is_string($state) ? TaxonomySubject::tryFrom($state) : $state;
    }
}
