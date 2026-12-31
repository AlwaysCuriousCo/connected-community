<div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2">
        @if ($post->type->is_question)
            <flux:badge :color="$post->solved_at ? 'green' : 'amber'" :icon="$post->solved_at ? 'check-circle' : 'question-mark-circle'">{{ $post->solved_at ? 'Solved' : 'Needs an answer' }}</flux:badge>
        @endif
        @if ($post->type->is_exchange)
            @if ($post->solved_at)
                <flux:badge color="green" icon="check-circle">{{ $post->type->done_label ?: 'Taken' }}</flux:badge>
            @elseif ($post->isAvailable())
                <flux:badge icon="clock">On the board for {{ now()->diffForHumans($post->expires_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</flux:badge>
            @else
                <flux:badge color="amber" icon="clock">No longer on the board</flux:badge>
            @endif
        @endif
        @if ($post->isWaitingForReview())
            <flux:badge color="amber">Waiting for review</flux:badge>
        @elseif ($post->isHidden())
            <flux:badge color="red">Hidden by an organizer</flux:badge>
        @endif

        @if ($canSolve)
            <flux:button wire:click="toggleSolved" size="sm">{{ $post->solved_at ? 'Not solved after all' : 'Mark as solved' }}</flux:button>
        @endif

        @if ($canTakeDown)
            @if ($post->isAvailable())
                <flux:button wire:click="take" size="sm">Mark as {{ str($post->type->done_label ?: 'taken')->lower() }}</flux:button>
            @endif
            @if (! $post->isHidden() && (! $post->isAvailable() || $post->expires_at->lte(now()->addWeek())))
                <flux:button wire:click="putUp" size="sm">{{ $post->isAvailable() ? 'Keep it up for another month' : 'Put it up for another month' }}</flux:button>
            @endif
        @endif

        <flux:dropdown>
            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="More for this post" />
            <flux:menu>
                @if ($isAuthor)
                    <flux:menu.item :href="route('posts.edit', $post)" icon="pencil">Edit</flux:menu.item>
                @endif
                @if ($isManager)
                    <flux:menu.item :wire:click="$post->isHidden() ? 'approve' : 'hide'" :icon="$post->isHidden() ? 'eye' : 'eye-slash'">{{ $post->isHidden() ? 'Show to everyone' : 'Hide' }}</flux:menu.item>
                @elseif (! $isAuthor)
                    <flux:menu.item wire:click="$set('reporting', true)" icon="flag">Report</flux:menu.item>
                @endif
                @if ($isAuthor || $isManager)
                    <flux:menu.item wire:click="remove" wire:confirm="Delete this post and its conversation?" icon="trash" variant="danger">Delete</flux:menu.item>
                @endif
            </flux:menu>
        </flux:dropdown>
    </div>

    @if ($post->isWaitingForReview() && $isAuthor)
        <flux:text>Thank you. An organizer reads the first post from everyone new, and then members can see it.</flux:text>
    @endif

    @if ($reported)
        <flux:callout icon="check-circle" heading="Thank you. An organizer will look at it." />
    @elseif ($reporting)
        <form wire:submit="sendReport" class="space-y-2">
            <flux:textarea wire:model="report" label="What is wrong with it? (optional)" description="Only organizers see this." rows="2" />
            <div class="flex gap-2">
                <flux:button type="submit" size="sm" variant="primary">Send report</flux:button>
                <flux:button wire:click="$set('reporting', false)" size="sm" variant="ghost">Cancel</flux:button>
            </div>
        </form>
    @endif
</div>
