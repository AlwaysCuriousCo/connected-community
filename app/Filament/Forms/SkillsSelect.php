<?php

namespace App\Filament\Forms;

use App\Models\Skill;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/**
 * Pick skills from the shared list, or propose one that is missing.
 * Proposing a name that already exists selects the existing skill.
 */
final class SkillsSelect
{
    public static function make(): Select
    {
        return Select::make('skills')
            ->relationship('skills', 'name', fn ($query) => $query->orderBy('name'))
            ->multiple()
            ->preload()
            ->searchable()
            ->createOptionForm([
                self::nameInput()->label('Skill'),
            ])
            ->createOptionUsing(fn (array $data): int => Skill::named($data['name'])->getKey())
            ->createOptionModalHeading('Add a missing skill')
            ->helperText('Pick from the list, or use + to add one that is missing.');
    }

    public static function nameInput(): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->maxLength(50)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (Skill::normalize((string) $value) === '') {
                    $fail('Use at least one letter or number.');
                }
            });
    }
}
