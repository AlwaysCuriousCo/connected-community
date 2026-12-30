<?php

namespace App\Filament\Member\Auth;

use App\Filament\Forms\SkillsSelect;
use App\Filament\Forms\TimezoneSelect;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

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
                SkillsSelect::make(),
                Toggle::make('directory_visible')
                    ->label('Show me in the member directory')
                    ->helperText('Other members see your name, photo, location, bio and skills. Your email address is never shown.'),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }
}
