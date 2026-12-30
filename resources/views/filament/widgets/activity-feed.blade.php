<x-filament-widgets::widget>
    <x-filament::section heading="Community activity">
        <x-storyfeed::feed
            :page="$stories"
            rail="actor"
            :viewer="auth()->user()"
            :timezone="$timezone"
            :renderers="['glyph' => fn (string $glyph): string => svg('heroicon-o-'.$glyph)->toHtml()]"
        >
            <x-slot name="empty">{{ $emptyMessage }}</x-slot>
        </x-storyfeed::feed>

        @if ($hasMore)
            <div class="mt-4">
                <x-filament::button color="gray" size="sm" wire:click="showMore">Show more</x-filament::button>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
