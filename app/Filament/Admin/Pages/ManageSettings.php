<?php

namespace App\Filament\Admin\Pages;

use App\Enums\EventView;
use App\Enums\Feature;
use App\Models\User;
use App\Support\WeeklyDigest;
use App\Support\Welcome;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * How the site behaves for everyone, one section per part of the site.
 *
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    protected static ?string $slug = 'settings';

    protected static ?string $title = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isActiveAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(['default_event_view' => EventView::default(), 'digest_day' => WeeklyDigest::day(), 'greeters' => Welcome::greeterIds()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Public events page')
                    ->schema([
                        ToggleButtons::make('default_event_view')
                            ->label('Default view')
                            ->helperText('What visitors see first. They can still switch to the other views.')
                            ->options(EventView::class)
                            ->inline()
                            ->required(),
                    ]),
                Section::make('Weekly summary')
                    ->visible(fn (): bool => Feature::WeeklyDigest->enabled())
                    ->schema([
                        Select::make('digest_day')
                            ->label('Goes out on')
                            ->helperText('At 8 in the morning, on the community\'s clock.')
                            ->options(array_combine(range(0, 6), CarbonImmutable::getDays()))
                            ->selectablePlaceholder(false)
                            ->required(),
                    ]),
                Section::make('Welcoming new members')
                    ->visible(fn (): bool => Feature::Welcome->enabled())
                    ->schema([
                        Select::make('greeters')
                            ->label('Who says hello')
                            ->helperText('They take turns, one for each new member. Leave it empty and community managers do it.')
                            ->multiple()
                            ->getSearchResultsUsing(fn (string $search): array => User::query()->reachable()->whereLike('name', '%'.addcslashes($search, '%_\\').'%')->orderBy('name')->limit(20)->pluck('name', 'id')->all())
                            ->getOptionLabelsUsing(fn (array $values): array => User::query()->whereKey($values)->pluck('name', 'id')->all()),
                    ]),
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

    public function save(): void
    {
        $settings = $this->form->getState();
        $settings['default_event_view']->makeDefault();

        if (isset($settings['digest_day'])) {
            WeeklyDigest::sendOn((int) $settings['digest_day']);
        }

        if (isset($settings['greeters'])) {
            Welcome::chooseGreeters($settings['greeters']);
        }

        Notification::make()->success()->title('Settings saved')->send();
    }
}
