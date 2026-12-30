<?php

namespace App\Filament\Community\Pages;

use App\Filament\Forms\TaxonomyFields;
use App\Models\Taxonomy;
use App\Models\Term;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

/**
 * The terms of one taxonomy: add, rename, reorder, merge duplicates,
 * delete. Each taxonomy gets its own menu entry. The panel itself is only
 * open to admins and community managers; see Role::panels().
 */
class ManageTerms extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'taxonomies/{taxonomy}';

    #[Locked]
    public Taxonomy $taxonomy;

    public function mount(Taxonomy $taxonomy): void
    {
        $this->taxonomy = $taxonomy;
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return Taxonomy::query()->orderedByPreference()->get()
            ->map(function (Taxonomy $taxonomy): NavigationItem {
                $url = static::getUrl(['taxonomy' => $taxonomy]);

                return NavigationItem::make($taxonomy->name)
                    ->key(static::class.':'.$taxonomy->slug)
                    ->group($taxonomy->applies_to->navigationGroup())
                    ->icon(Heroicon::OutlinedTag)
                    // After the things they sort.
                    ->sort(10)
                    ->isActiveWhen(fn (): bool => original_request()->url() === $url)
                    ->url($url);
            })
            ->all();
    }

    public function getTitle(): string
    {
        return $this->taxonomy->name;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $taxonomy = $this->taxonomy;
        $singular = Str::lcfirst($taxonomy->singular_name);
        $subject = $taxonomy->applies_to->getLabel();
        $relation = $taxonomy->applies_to->relation();

        return $table
            ->query(fn (): Builder => Term::query()->whereBelongsTo($taxonomy))
            ->modelLabel($singular)
            ->pluralModelLabel(Str::lcfirst($taxonomy->name))
            ->recordTitleAttribute('name')
            ->defaultSort(fn (Builder $query) => $query->orderedByPreference())
            ->reorderable('sort_order')
            ->paginatedWhileReordering(false)
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make("{$relation}_count")
                    ->label($subject)
                    ->counts($relation)
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->date()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->schema([$this->nameInput()])
                    ->using(fn (array $data): Term => $taxonomy->terms()->create($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Rename')
                    ->schema([$this->nameInput()]),
                Action::make('merge')
                    ->icon(Heroicon::OutlinedArrowsPointingIn)
                    ->modalHeading(fn (Term $record): string => "Merge \"{$record->name}\" into another {$singular}")
                    ->modalDescription("{$subject} with this {$singular} get the one you pick instead, and this one is removed from the list.")
                    ->modalSubmitActionLabel('Merge')
                    ->schema([
                        Select::make('target')
                            ->label('Keep')
                            ->options(fn (Term $record): array => $taxonomy->terms()->whereKeyNot($record->getKey())->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(fn (Term $record, array $data) => $record->mergeInto($taxonomy->terms()->findOrFail($data['target'])))
                    ->successNotificationTitle("{$taxonomy->name} merged"),
                DeleteAction::make()
                    ->modalDescription(function (Term $record) use ($relation, $subject): string {
                        $used = $record->{$relation}()->count();
                        $subject = Str::lower($subject);

                        return $used === 0
                            ? 'Nothing uses it.'
                            : "It comes off {$used} ".($used === 1 ? Str::singular($subject) : $subject).'. To move them to another one, use Merge instead.';
                    }),
            ]);
    }

    private function nameInput(): TextInput
    {
        return TaxonomyFields::termName()
            // Names carried over from older free-text fields can be longer than new ones.
            ->maxLength(255)
            ->rule(fn (?Term $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                $existing = $this->taxonomy->terms()
                    ->where('normalized_name', Term::normalize((string) $value))
                    ->whereKeyNot($record?->getKey())
                    ->first();

                if ($existing) {
                    $fail("This matches \"{$existing->name}\", which is already on the list.");
                }
            });
    }
}
