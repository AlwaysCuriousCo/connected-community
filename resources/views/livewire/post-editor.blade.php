<form wire:submit="save" class="space-y-6">
    <flux:radio.group wire:model.live="type" label="What is it?">
        @foreach ($this->types as $option)
            <flux:radio :value="$option->id" :label="$option->name" />
        @endforeach
    </flux:radio.group>

    @if (! $post && \App\Enums\Feature::Search->enabled())
        <flux:input wire:model.live.debounce.500ms="title" label="Title" maxlength="150" />
    @else
        <flux:input wire:model="title" label="Title" maxlength="150" />
    @endif

    @if ($this->similar->isNotEmpty())
        <flux:callout icon="light-bulb" heading="Is it one of these?">
            <flux:callout.text>
                <ul class="space-y-1">
                    @foreach ($this->similar as $question)
                        <li wire:key="similar-{{ $question->id }}"><flux:callout.link :href="$question->url()" target="_blank">{{ $question->title }}</flux:callout.link>@if ($question->solved_at) (solved)@endif</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    <flux:textarea wire:model="body" label="Tell us about it" :description="$this->types->firstWhere('id', $type)?->prompt" rows="8" />

    @if ($this->taxonomies->isNotEmpty())
        <div class="space-y-2">
            @if (count($skills) < \App\Livewire\PostEditor::MAX_SKILLS)
                <flux:select wire:model.live="skill" label="What do people need to know to help you?" description="Optional, up to three. We ask a few members who listed it.">
                    <flux:select.option value="">Choose one</flux:select.option>
                    @foreach ($this->taxonomies as $taxonomy)
                        <optgroup label="{{ $taxonomy->name }}">
                            @foreach ($taxonomy->terms->whereNotIn('id', $skills) as $term)
                                <flux:select.option :value="$term->id">{{ $term->name }}</flux:select.option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </flux:select>
            @endif
            <div class="flex flex-wrap gap-2">
                @foreach ($this->taxonomies->pluck('terms')->collapse()->whereIn('id', $skills) as $term)
                    <flux:button wire:key="skill-{{ $term->id }}" wire:click="dropSkill({{ $term->id }})" size="sm" icon:trailing="x-mark" aria-label="Remove {{ $term->name }}">{{ $term->name }}</flux:button>
                @endforeach
            </div>
        </div>
    @endif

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

    @if ($isExchange && ! $post)
        <flux:select wire:model="days" label="Show it for" description="You can take it down sooner, or put it up again.">
            @foreach (\App\Livewire\PostEditor::DAYS as $value => $label)
                <flux:select.option :$value>{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif

    @if (\App\Enums\Feature::Polls->enabled() && ! $isExchange)
        <details class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" @if ($pollQuestion !== '' || $errors->has('pollAnswers')) open @endif wire:ignore.self>
            <summary class="cursor-pointer font-medium">{{ $post?->poll ? 'Poll' : 'Add a poll' }}</summary>
            <flux:input wire:model="pollQuestion" label="Question" placeholder="Which Saturday suits a shop tour?" maxlength="200" class="mt-4" />
            <flux:textarea wire:model="pollAnswers" label="Answers, one on each line" :description="$post?->poll ? 'Changing the words of an answer removes its votes.' : null" rows="4" />
            <flux:checkbox wire:model="pollMultiple" label="People can pick several" />
            <flux:checkbox wire:model="pollAnonymous" label="Do not show who picked what" />
        </details>
    @endif

    @if (\App\Enums\Feature::LivingHome->enabled() && ! $isExchange)
        <flux:checkbox wire:model="public" label="Show this to everyone, not only members" description="Visitors see it with your name, and it can appear on the home page. What others say about it stays with members." />
    @endif

    <div class="flex items-center gap-2">
        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="photos,save">{{ $post ? 'Save' : 'Post' }}</flux:button>
        <flux:button :href="$post ? $post->url() : route($isExchange ? 'exchange.index' : 'posts.index')" variant="ghost">Cancel</flux:button>
    </div>
</form>
