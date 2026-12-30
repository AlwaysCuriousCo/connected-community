<form wire:submit="save" class="space-y-6">
    <flux:radio.group wire:model.live="type" label="What is it?">
        @foreach ($this->types as $option)
            <flux:radio :value="$option->id" :label="$option->name" />
        @endforeach
    </flux:radio.group>

    <flux:input wire:model="title" label="Title" maxlength="150" />

    <flux:textarea wire:model="body" label="Tell us about it" :description="$this->types->firstWhere('id', $type)?->prompt" rows="8" />

    @if ($post?->getMedia('photos')->whereNotIn('id', $removed)->isNotEmpty())
        <div class="flex flex-wrap gap-3">
            @foreach ($post->getMedia('photos')->whereNotIn('id', $removed) as $photo)
                <div wire:key="saved-{{ $photo->id }}" class="space-y-1">
                    <img src="{{ route('posts.photo', [$post, $photo->id, 'small' => 1]) }}" alt="Photo {{ $loop->iteration }}" class="h-28 rounded-lg object-cover">
                    <flux:button wire:click="$set('removed.{{ count($removed) }}', {{ $photo->id }})" size="xs" variant="ghost">Remove</flux:button>
                </div>
            @endforeach
        </div>
    @endif

    <x-photo-picker :$photos />

    <div class="flex items-center gap-2">
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="photos,save">{{ $post ? 'Save' : 'Post' }}</flux:button>
        <flux:button :href="$post ? $post->url() : route('posts.index')" variant="ghost">Cancel</flux:button>
    </div>
</form>
