{{-- $photos comes from App\Support\MemberProfile. A photo opens in place, above the others. --}}
<div
    x-data="{
        photos: @js($photos),
        shown: null,
        show(index) {
            this.shown = index
            this.$nextTick(() => this.$refs.stage?.scrollIntoView({ block: 'nearest' }))
        },
        step(by) { this.show((this.shown + by + this.photos.length) % this.photos.length) },
    }"
    x-on:keydown.left="if (shown !== null) step(-1)"
    x-on:keydown.right="if (shown !== null) step(1)"
    class="space-y-3"
>
    <template x-if="shown !== null">
        <figure x-ref="stage" class="space-y-2">
            <div class="relative">
                <img x-bind:src="photos[shown].url" x-bind:alt="photos[shown].caption ?? 'Photo ' + (shown + 1)" class="h-[50vh] w-full rounded-lg bg-gray-100 object-contain dark:bg-gray-800">
                <div class="absolute inset-x-2 bottom-2 flex justify-between" x-show="photos.length > 1">
                    <x-filament::button color="gray" size="sm" icon="heroicon-m-chevron-left" x-on:click="step(-1)">Previous</x-filament::button>
                    <x-filament::button color="gray" size="sm" icon="heroicon-m-chevron-right" icon-position="after" x-on:click="step(1)">Next</x-filament::button>
                </div>
            </div>
            <figcaption x-show="photos[shown].link" class="text-sm text-gray-500 dark:text-gray-400">
                From <a x-bind:href="photos[shown].link" x-text="photos[shown].caption" class="font-medium text-primary-600 hover:underline dark:text-primary-400"></a>
            </figcaption>
        </figure>
    </template>

    <ul class="grid grid-cols-3 gap-2 sm:grid-cols-4">
        @foreach ($photos as $index => $photo)
            <li>
                <button
                    type="button"
                    x-on:click="show(shown === {{ $index }} ? null : {{ $index }})"
                    x-bind:aria-pressed="shown === {{ $index }}"
                    x-bind:class="shown === {{ $index }} && 'ring-2 ring-primary-600'"
                    class="block w-full overflow-hidden rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600"
                >
                    <img src="{{ $photo['small'] }}" alt="Show {{ $photo['caption'] ?? 'photo '.($index + 1) }}" loading="lazy" class="aspect-square w-full object-cover transition hover:opacity-90">
                </button>
            </li>
        @endforeach
    </ul>
</div>
