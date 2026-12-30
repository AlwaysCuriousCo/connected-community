<?php

namespace App\Filament\Member\Auth;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Filament\Forms\TaxonomyFields;
use App\Filament\Forms\TimezoneSelect;
use App\Models\Taxonomy;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
                Toggle::make('directory_visible')
                    ->label('Show me in the member directory')
                    ->helperText(fn (): string => 'Other members see your '.Arr::join([
                        'name', 'photo', 'location', 'bio',
                        ...Taxonomy::for(TaxonomySubject::Members)->map(fn (Taxonomy $taxonomy): string => Str::lcfirst($taxonomy->fieldLabel())),
                    ], ', ', ' and ').'.'.(Feature::Attendees->enabled() ? ' Event pages also show members that you are going.' : '').' Your email address is never shown.'),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }
}
