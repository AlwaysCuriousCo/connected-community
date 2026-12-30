<?php

namespace App\Filament\Community\Resources\Members\Actions;

use App\Enums\MembershipMode;
use App\Filament\Admin\Resources\Users\Actions\SendInvitationAction;
use App\Filament\Community\Resources\Members\MemberResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * Invites someone with an ordinary account. Staff roles are given in the
 * admin panel only.
 */
final class AddMemberAction
{
    public static function make(): Action
    {
        return Action::make('addMember')
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalDescription('They get an email with a link to choose their own password. Until they use it, you find them under Not members.'
                .(MembershipMode::chargesDues() ? ' They also need a paid membership before they count as a member.' : ''))
            ->modalSubmitActionLabel('Send invitation')
            ->visible(fn (): bool => MemberResource::managesMembers())
            ->schema([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(User::class, 'email')
                    ->validationMessages(['unique' => 'Someone with this email address already has an account. Look under Not members and Suspended too.']),
            ])
            ->action(fn (array $data) => SendInvitationAction::send(
                User::create([...$data, 'password' => Str::password(40)]),
            ));
    }
}
