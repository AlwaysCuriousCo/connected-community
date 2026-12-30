<?php

namespace App\Models\Concerns;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Member\Resources\Directory\Actions\ViewProfileAction;
use App\Filament\Member\Resources\Directory\DirectoryResource;

/**
 * Who may look up whom. What a profile shows is in App\Support\MemberProfile.
 */
trait HasMemberProfile
{
    /** Photos of their work. Posts and comments take fewer; see HasPhotos. */
    public const MAX_GALLERY_PHOTOS = 12;

    /** Members and staff, while the directory is switched on. */
    public function canSeeDirectory(): bool
    {
        return Feature::Directory->enabled()
            && ! $this->isSuspended()
            && ($this->isMember() || $this->hasAnyRole(Role::cases()));
    }

    /**
     * Where this viewer can read about this person, for linking a name. Null
     * when they are not listed in the directory or the viewer may not see it.
     * Load the whole user: a partial select reads as not listed.
     */
    public function profileUrl(?self $viewer): ?string
    {
        if (! $viewer?->canSeeDirectory() || ! $this->isInDirectory()) {
            return null;
        }

        return DirectoryResource::getUrl('index', [
            'tableAction' => ViewProfileAction::NAME,
            'tableActionRecord' => $this->getKey(),
        ], panel: 'member');
    }

    /** Their gallery: their own, a listed member's, or anyone's for community managers. */
    public function photosOpenTo(self $viewer): bool
    {
        return ! $viewer->isSuspended()
            && ($this->is($viewer) || $viewer->managesCommunity() || ($viewer->canSeeDirectory() && $this->isInDirectory()));
    }
}
