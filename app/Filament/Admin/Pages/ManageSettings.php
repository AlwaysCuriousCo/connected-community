<?php

namespace App\Filament\Admin\Pages;

use App\Enums\EventView;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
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
        $this->form->fill(['default_event_view' => EventView::default()]);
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
        $this->form->getState()['default_event_view']->makeDefault();

        Notification::make()->success()->title('Settings saved')->send();
    }
}
