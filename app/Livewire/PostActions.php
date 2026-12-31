<?php

namespace App\Livewire;

use App\Models\Post;
use App\Models\User;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * What can be done with a post on its page, and whether it is solved.
 */
class PostActions extends Component
{
    #[Locked]
    public Post $post;

    public bool $reporting = false;

    public string $report = '';

    public bool $reported = false;

    #[On('post-solved')]
    public function refreshPost(): void
    {
        $this->post->refresh();
    }

    public function toggleSolved(): void
    {
        abort_unless($this->post->canBeSolvedBy($this->reader()), 403);

        $this->post->solved_at ? $this->post->reopen() : $this->post->solve();
    }

    public function take(): void
    {
        abort_unless($this->post->canBeTakenDownBy($this->reader()), 403);
        $this->post->solve();
    }

    public function putUp(): void
    {
        abort_unless($this->post->canBeTakenDownBy($this->reader()) && ! $this->post->isHidden(), 403);
        $this->post->putUp();
    }

    public function sendReport(): void
    {
        $this->validate(['report' => ['nullable', 'string', 'max:1000']]);
        $this->post->report($this->reader(), $this->report);

        $this->reset('reporting', 'report');
        $this->reported = true;
    }

    public function hide(): void
    {
        abort_unless($this->post->moderatedBy($this->reader()), 403);
        $this->post->hide($this->reader());
    }

    public function approve(): void
    {
        abort_unless($this->post->moderatedBy($this->reader()), 403);
        $this->post->approve($this->reader());
    }

    public function remove(): void
    {
        $user = $this->reader();
        abort_unless($this->post->isBy($user) || $this->post->moderatedBy($user), 403);
        $this->post->delete();

        $this->redirectRoute($this->post->type->is_exchange ? 'exchange.index' : 'posts.index', navigate: true);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.post-actions', [
            'isAuthor' => $this->post->isBy($user),
            'isManager' => $this->post->moderatedBy($user),
            'canTakeDown' => $this->post->canBeTakenDownBy($user),
            'canSolve' => $this->post->canBeSolvedBy($user),
        ]);
    }

    private function reader(): User
    {
        $user = auth()->user();
        abort_unless($user !== null && $this->post->isOpenTo($user), 403);

        return $user;
    }
}
