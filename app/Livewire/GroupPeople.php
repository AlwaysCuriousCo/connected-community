<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Models\Group;
use App\Models\User;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Who is in a group, joining and leaving it, and for its leaders, letting people in.
 */
class GroupPeople extends Component
{
    #[Locked]
    public Group $group;

    public function join(): void
    {
        $this->group->join($this->reader());
        $this->reload();
    }

    /** Also takes back a request. */
    public function leave(): void
    {
        $this->group->remove($this->reader());
        $this->reload();
    }

    public function admit(int $userId): void
    {
        $this->leader();
        $this->group->welcomeIn($this->group->requests()->findOrFail($userId));
    }

    public function remove(int $userId): void
    {
        $this->leader();
        $this->group->remove($this->group->people()->findOrFail($userId));
    }

    public function render(): View
    {
        $user = $this->reader();
        $isMember = $this->group->hasMember($user);
        $isLeader = $this->group->isLedBy($user);
        $members = $this->group->members()->with('media')->orderByPivot('is_leader', 'desc')->orderBy('name');

        return view('livewire.group-people', [
            'isMember' => $isMember,
            'isLeader' => $isLeader,
            'hasAsked' => ! $isMember && $this->group->requests()->whereKey($user)->exists(),
            'count' => $this->group->members()->count(),
            // In it, people know each other. To others only those are named who chose to be listed.
            'people' => match (true) {
                $isMember || $isLeader => $members->get(),
                $this->group->is_private => collect(),
                default => $members->inDirectory()->get(),
            },
            'requests' => $isLeader ? $this->group->requests()->with('media')->orderByPivot('created_at')->get() : collect(),
        ]);
    }

    /** The rest of the page depends on whether they are in it. */
    private function reload(): void
    {
        $this->redirect(route('groups.show', $this->group), navigate: true);
    }

    /** Asked again on every action: access can end while the page is open. */
    private function reader(): User
    {
        $user = auth()->user();
        abort_unless($user !== null && Feature::Groups->enabled() && $user->canTakePart(), 403);

        return $user;
    }

    private function leader(): void
    {
        abort_unless($this->group->isLedBy($this->reader()), 403);
    }
}
