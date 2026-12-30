@props(['subject'])

{{-- Eager load reactions.user. The Livewire component around it has react($kind, $commentId). --}}
@php($user = auth()->user())
@php($mayReact = ! $subject->isBy($user))
@php($comment = $subject instanceof \App\Models\Comment ? $subject->id : 'null')

<div class="flex flex-wrap gap-1">
    @foreach ($subject->reactionKinds() as $kind)
        @php($given = $subject->reactions->where('kind', $kind))
        @php($names = $given->take(8)->pluck('user.name')->join(', ').($given->count() > 8 ? ' and '.($given->count() - 8).' more' : ''))
        @if ($mayReact)
            @php($isMine = $given->contains('user_id', $user->id))
            <flux:button
                wire:click="react('{{ $kind->value }}', {{ $comment }})"
                size="xs"
                :variant="$isMine ? 'filled' : 'ghost'"
                :icon="$kind->icon()"
                :icon:variant="$isMine ? 'micro' : 'outline'"
                :aria-pressed="$isMine ? 'true' : 'false'"
                :title="$names ?: null"
            >{{ $kind->getLabel() }}@if ($given->isNotEmpty()) <span class="text-zinc-500">{{ $given->count() }}</span>@endif</flux:button>
        @elseif ($given->isNotEmpty())
            <flux:badge size="sm" :icon="$kind->icon()" :title="$names">{{ $kind->getLabel() }} {{ $given->count() }}</flux:badge>
        @endif
    @endforeach
</div>
