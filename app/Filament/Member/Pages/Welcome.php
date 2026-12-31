<?php

namespace App\Filament\Member\Pages;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Filament\Forms\TaxonomyFields;
use App\Models\Event;
use App\Models\Post;
use App\Models\User;
use App\Support\Welcome as WelcomeSupport;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Three quick steps after joining. Each is saved as they go on to the next,
 * and all of it can be skipped.
 *
 * @property-read Schema $form
 */
class Welcome extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'welcome';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Decided once, so the step does not disappear while they are on it. */
    #[Locked]
    public bool $canGreet = false;

    public static function canAccess(): bool
    {
        return Feature::Welcome->enabled() && (bool) auth()->user()?->hasVerifiedEmail();
    }

    public function getTitle(): string
    {
        return 'Welcome to '.config('app.name');
    }

    public function mount(): void
    {
        $this->canGreet = WelcomeSupport::greetingType() !== null && WelcomeSupport::isNew($this->user()) && $this->user()->canTakePart() && ! $this->hasGreeted();
        $this->form->fill(['directory_visible' => $this->user()->directory_visible ? 'yes' : null]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('skip')->label('Skip for now')->color('gray')->action(fn () => $this->finish()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->model($this->user())
            ->components([
                Wizard::make([
                    Step::make('About you')
                        ->description('So people recognise you')
                        ->schema([
                            SpatieMediaLibraryFileUpload::make('avatar')->label('A photo of you')->collection('avatar')->avatar(),
                            ...TaxonomyFields::for(TaxonomySubject::Members, enforceRequired: false),
                            Radio::make('directory_visible')
                                ->label('Can other members find you?')
                                ->helperText('Never your email address. You can change this in your profile at any time.')
                                ->options([
                                    'yes' => 'Yes, show my name, photo and what I listed to other members',
                                    'no' => 'No, not now',
                                ])
                                ->visible(fn (): bool => Feature::Directory->enabled() || Feature::Attendees->enabled())
                                ->required(),
                        ])
                        ->afterValidation(function (Step $component, Get $get): void {
                            $component->getChildSchema()->saveRelationships();
                            $this->user()->forceFill([
                                'directory_visible' => $get('directory_visible') === null ? $this->user()->directory_visible : $get('directory_visible') === 'yes',
                                'welcomed_at' => now(),
                            ])->save();
                        }),
                    Step::make('Say hello')
                        ->description('Optional')
                        ->visible(fn (): bool => $this->canGreet)
                        ->schema([
                            Textarea::make('hello')
                                ->label('Introduce yourself to the other members')
                                ->helperText(fn (): ?string => WelcomeSupport::greetingType()?->prompt)
                                ->placeholder("Hi, I'm …")
                                ->rows(5)
                                ->maxLength(5000),
                        ])
                        ->afterValidation(fn (Get $get) => $this->sayHello(trim((string) $get('hello')))),
                    Step::make('Your first event')
                        ->description('Where you meet people')
                        ->schema([
                            View::make('filament.member.first-events')
                                ->viewData(fn (): array => ['events' => Event::query()->suggestedToNewcomers($this->user())->with('location')->get()]),
                        ]),
                ])
                    ->submitAction(Action::make('finish')->label('Done')->submit('finish')),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('finish'),
        ]);
    }

    public function finish(): void
    {
        $this->user()->forceFill(['welcomed_at' => $this->user()->welcomed_at ?? now()])->save();

        $this->redirect(Dashboard::getUrl());
    }

    /** Going back and forth does not post it twice. */
    private function sayHello(string $body): void
    {
        $type = WelcomeSupport::greetingType();

        if ($body === '' || $type === null || ! $this->user()->canTakePart() || $this->hasGreeted()) {
            return;
        }

        $post = DB::transaction(function () use ($body, $type): Post {
            $post = (new Post)->author()->associate($this->user());
            $post->fill(['post_type_id' => $type->getKey(), 'title' => 'Hello from '.Str::limit($this->user()->name, 130), 'body' => $body])->save();
            $post->publishOrHold();

            return $post;
        });

        Notification::make()->success()
            ->title($post->isHidden() ? 'Thank you. An organizer reads the first post from everyone new, and then members see it.' : 'Thank you. Members can see it now.')
            ->send();
    }

    private function hasGreeted(): bool
    {
        return Post::query()->whereBelongsTo($this->user(), 'author')->whereRelation('type', 'is_greeting', true)->exists();
    }

    private function user(): User
    {
        return auth()->user();
    }
}
