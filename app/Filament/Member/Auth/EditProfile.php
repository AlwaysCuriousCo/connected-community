<?php

namespace App\Filament\Member\Auth;

use App\Enums\Delivery;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Enums\TaxonomySubject;
use App\Filament\Forms\GalleryUpload;
use App\Filament\Forms\TaxonomyFields;
use App\Filament\Forms\TimezoneSelect;
use App\Models\LibraryItem;
use App\Models\Taxonomy;
use App\Models\User;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                SpatieMediaLibraryFileUpload::make('avatar')
                    ->collection('avatar')
                    ->avatar(),
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                Textarea::make('bio')
                    ->rows(3)
                    ->maxLength(2000),
                TextInput::make('location')
                    ->placeholder('Neighbourhood or town'),
                TimezoneSelect::make(),
                ...TaxonomyFields::for(TaxonomySubject::Members),
                GalleryUpload::make(),
                Toggle::make('directory_visible')
                    ->label(fn (): string => Feature::Directory->enabled() ? 'Show me in the member directory' : 'Show my name on events I am going to')
                    ->visible(fn (): bool => Feature::Directory->enabled() || Feature::Attendees->enabled())
                    ->helperText(fn (): string => ! Feature::Directory->enabled() ? 'Members see your name and photo there. Everyone else is only counted.' : 'Other members see your '.Arr::join([
                        'name', 'photo', 'location', 'bio',
                        ...LibraryItem::acceptsFiles() ? ['photos of your work'] : [],
                        ...Taxonomy::for(TaxonomySubject::Members)->map(fn (Taxonomy $taxonomy): string => Str::lcfirst($taxonomy->fieldLabel())),
                    ], ', ', ' and ').'.'.(Feature::Attendees->enabled() ? ' Event pages also show members that you are going.' : '').' Your email address is never shown.'),
                Toggle::make('accepts_messages')
                    ->label('Let other members send me a message')
                    ->visible(fn (): bool => Feature::Messages->enabled() && Feature::Directory->enabled())
                    ->helperText('They find you in the directory, and it arrives by email without showing your address. When this is off, only people you already wrote with can answer you.'),
                Section::make('What we email you')
                    ->description('Everything also shows under the bell. We always email you about events you signed up for.')
                    ->schema(array_map(self::deliveryField(...), NotificationTopic::availableTo(auth()->user()))),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    /** The same choices as the page that emails link to; see ChoosesNotifications. */
    private static function deliveryField(NotificationTopic $topic): Radio
    {
        return Radio::make("delivery_{$topic->value}")
            ->label($topic->getLabel())
            ->options($topic->choices())
            ->required()
            ->dehydrated(false)
            ->afterStateHydrated(fn (Radio $component, User $record) => $component->state($record->deliveryFor($topic)->value))
            ->saveRelationshipsUsing(function (User $record, string $state) use ($topic): void {
                $delivery = Delivery::from($state);

                // Only a real choice is stored, so a changed default still reaches everyone else.
                if ($record->deliveryFor($topic) !== $delivery) {
                    $record->chooseDelivery($topic, $delivery);
                }
            });
    }
}
