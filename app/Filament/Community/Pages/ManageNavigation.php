<?php

namespace App\Filament\Community\Pages;

use App\Enums\TaxonomySubject;
use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Pages\Support\Blocks;
use App\Models\Page as PageModel;
use App\Models\Taxonomy;
use App\Models\Term;
use App\Support\Navigation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use UnitEnum;

/**
 * The public site's main menu: order, labels, dropdowns. See
 * App\Support\Navigation for how each kind of link is shown.
 *
 * @property-read Schema $form
 * @property-read array<int, string> $pageOptions
 * @property-read array<string, array<int, string>> $termOptions
 * @property-read array<int, string> $taxonomyOptions
 */
class ManageNavigation extends Page
{
    use ForCommunityManagers;

    protected static ?string $slug = 'site-menu';

    protected static ?string $title = 'Site menu';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?int $navigationSort = 10;

    protected ?string $subheading = 'The links across the top of the public site. Drag to reorder. A page shows once it is published.';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['items' => Navigation::stored()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Repeater::make('items')
                    ->hiddenLabel()
                    ->schema([
                        ...$this->linkFields(['taxonomy' => 'All event categories, as a dropdown'], guestsOnlyHelp: 'Hides its dropdown from members too.'),
                        Repeater::make('children')
                            ->label('Dropdown links')
                            ->schema($this->linkFields())
                            ->itemLabel($this->linkLabel(...))
                            ->columns(2)
                            ->collapsed()
                            ->defaultItems(0)
                            ->addActionLabel('Add dropdown link')
                            ->visible(fn (Get $get): bool => $get('type') !== 'taxonomy')
                            ->columnSpanFull(),
                    ])
                    ->itemLabel($this->linkLabel(...))
                    ->columns(2)
                    ->collapsed()
                    ->defaultItems(0)
                    ->addActionLabel('Add link'),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->submit('save')->keyBindings(['mod+s'])]),
                ]),
        ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')
                ->label('Use the default menu')
                ->color('gray')
                ->visible(fn (): bool => Navigation::isCustomised())
                ->requiresConfirmation()
                ->modalDescription('This removes the menu you arranged. The site goes back to the built-in sections, then the pages set to show in the menu.')
                ->action(function (): void {
                    Navigation::save([]);
                    $this->mount();

                    Notification::make()->success()->title('Default menu restored')->send();
                }),
        ];
    }

    public function save(): void
    {
        Navigation::save($this->form->getState()['items'] ?? []);
        $this->mount();

        Notification::make()->success()->title('Site menu saved')->send();
    }

    /**
     * @param  array<string, string>  $extraTypes
     * @return array<Component>
     */
    private function linkFields(array $extraTypes = [], ?string $guestsOnlyHelp = null): array
    {
        return [
            Select::make('type')
                ->label('Links to')
                ->options([
                    'page' => 'Page',
                    'route' => 'Built-in section',
                    'term' => 'Events in one category',
                    ...$extraTypes,
                    'url' => 'Web address',
                ])
                ->default('page')
                ->selectablePlaceholder(false)
                ->live()
                ->required(),
            Select::make('page_id')
                ->label('Page')
                ->options(fn (): array => $this->pageOptions)
                ->searchable()
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => $get('type') === 'page'),
            Select::make('route')
                ->label('Section')
                ->options(Navigation::sections())
                ->helperText(fn (Get $get): ?string => $get('route') === 'posts.index' ? 'Only members see it, while Show, tell and ask is switched on in the Admin panel.' : null)
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => $get('type') === 'route'),
            Select::make('term_id')
                ->label('Category')
                ->options(fn (): array => $this->termOptions)
                ->searchable()
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => $get('type') === 'term'),
            Select::make('taxonomy_id')
                ->label('Categories')
                ->options(fn (): array => $this->taxonomyOptions)
                ->live()
                ->required()
                ->visible(fn (Get $get): bool => $get('type') === 'taxonomy'),
            TextInput::make('url')
                ->label('Web address')
                ->placeholder('https://… or /events')
                ->rule(Blocks::LINK_RULE)
                ->maxLength(2048)
                ->required()
                ->visible(fn (Get $get): bool => $get('type') === 'url'),
            TextInput::make('label')
                ->maxLength(60)
                ->live(onBlur: true)
                ->required(fn (Get $get): bool => $get('type') === 'url')
                ->helperText(fn (Get $get): ?string => $get('type') === 'url' ? null : 'Leave empty to use its own name.'),
            Toggle::make('guests_only')
                ->label('Only for signed-out visitors')
                ->helperText($guestsOnlyHelp)
                ->inline(false),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function linkLabel(array $state): ?string
    {
        if (filled($state['label'] ?? null)) {
            return $state['label'];
        }

        return match ($state['type'] ?? null) {
            'page' => $this->pageOptions[$state['page_id'] ?? null] ?? null,
            'route' => Navigation::sections()[$state['route'] ?? null] ?? null,
            'term' => array_replace(...array_values($this->termOptions ?: [[]]))[$state['term_id'] ?? null] ?? null,
            'taxonomy' => $this->taxonomyOptions[$state['taxonomy_id'] ?? null] ?? null,
            default => null,
        } ?? 'New link';
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function pageOptions(): array
    {
        return PageModel::query()->orderBy('title')->get(['id', 'title', 'status', 'published_at'])
            ->mapWithKeys(fn (PageModel $page): array => [$page->id => $page->title.($page->isPublished() ? '' : ' (not published)')])
            ->all();
    }

    /**
     * @return array<string, array<int, string>>
     */
    #[Computed]
    public function termOptions(): array
    {
        return $this->eventTaxonomies()->load('terms')
            ->mapWithKeys(fn (Taxonomy $taxonomy): array => [$taxonomy->name => $taxonomy->terms->mapWithKeys(fn (Term $term): array => [$term->id => $term->name])->all()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function taxonomyOptions(): array
    {
        return $this->eventTaxonomies()->pluck('name', 'id')->all();
    }

    /**
     * @return Collection<int, Taxonomy>
     */
    private function eventTaxonomies(): Collection
    {
        return Taxonomy::for(TaxonomySubject::Events)->where('show_in_filters', true);
    }
}
