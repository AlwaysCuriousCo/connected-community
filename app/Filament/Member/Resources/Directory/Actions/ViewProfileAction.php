<?php

namespace App\Filament\Member\Resources\Directory\Actions;

use App\Models\User;
use App\Support\MemberProfile;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Illuminate\Support\HtmlString;

/**
 * A member's profile in a popup over the directory. It has an address of its
 * own; see User::profileUrl().
 */
class ViewProfileAction
{
    public const NAME = 'profile';

    public static function make(): Action
    {
        return Action::make(self::NAME)
            ->label('View profile')
            ->link()
            ->modalHeading(fn (User $record): HtmlString => new HtmlString(view('filament.member.directory.profile-heading', ['member' => $record])->render()))
            ->modalContent(fn (User $record) => view('filament.member.directory.profile', ['profile' => MemberProfile::of($record, auth()->user())]))
            ->modalWidth(Width::ThreeExtraLarge)
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalAutofocus(false)
            ->extraModalFooterActions([SendMessageAction::make()])
            ->modalSubmitAction(false)
            ->modalCancelAction(false);
    }
}
