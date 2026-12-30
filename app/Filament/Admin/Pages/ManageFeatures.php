<?php

namespace App\Filament\Admin\Pages;

use App\Enums\Feature;
use App\Filament\Admin\Concerns\ForAdmins;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * One switch per App\Enums\Feature.
 *
 * @property-read Schema $form
 */
class ManageFeatures extends Page
{
    use ForAdmins;

    protected static ?string $slug = 'features';

    protected static ?string $title = 'Features';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected ?string $subheading = 'Turning a feature off hides it from everyone. What people already added is kept and comes back when you turn it on again.';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(collect(Feature::cases())
            ->mapWithKeys(fn (Feature $feature): array => [$feature->value => $feature->isSwitchedOn()])
            ->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()->schema(array_map(
                    fn (Feature $feature): Toggle => Toggle::make($feature->value)
                        ->label($feature->getLabel())
                        ->helperText($feature->description().($feature->requires() ? " Needs {$feature->requires()->getLabel()}." : '')),
                    Feature::cases(),
                )),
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
        foreach ($this->form->getState() as $feature => $on) {
            Feature::from($feature)->switch((bool) $on);
        }

        // A switch can add or remove menu entries.
        $this->dispatch('refresh-sidebar');
        $this->dispatch('refresh-topbar');

        Notification::make()->success()->title('Features saved')->send();
    }
}
