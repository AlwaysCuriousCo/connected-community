<?php

namespace App\Filament\Member\Resources\Directory\Actions;

use App\Enums\Feature;
use App\Filament\Member\Pages\Messages;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/** On a member's card and in their profile, for people who accept messages. */
class SendMessageAction
{
    public static function make(): Action
    {
        return Action::make('message')
            ->label('Send a message')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->visible(fn (User $record): bool => Feature::Messages->enabled() && $record->accepts_messages && $record->isNot(auth()->user()) && auth()->user()->canTakePart())
            ->url(fn (User $record): string => Messages::getUrl(['to' => $record->getKey()], panel: 'member'));
    }
}
