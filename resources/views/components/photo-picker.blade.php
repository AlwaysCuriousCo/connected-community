@props(['photos' => []])

{{-- For components that use App\Livewire\Concerns\UploadsPhotos. The slot goes beside the button. --}}
<div class="space-y-3">
    @if ($photos)
        <div class="flex flex-wrap gap-2">
            @foreach ($photos as $index => $photo)
                <flux:badge wire:key="photo-{{ $index }}">
                    {{ str($photo->getClientOriginalName())->limit(24) }}
                    <flux:badge.close wire:click="removePhoto({{ $index }})" aria-label="Remove photo" />
                </flux:badge>
            @endforeach
        </div>
    @endif
    <flux:error name="photos" />
    <flux:error name="photos.*" />

    <div class="flex flex-wrap items-center gap-2">
        {{ $before ?? '' }}
        @if (\App\Models\LibraryItem::acceptsFiles())
            <flux:button as="label" icon="photo" class="cursor-pointer">
                <span wire:loading.remove wire:target="photos">Add photos</span>
                <span wire:loading wire:target="photos">Uploading…</span>
                <input type="file" wire:model="photos" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
            </flux:button>
        @endif
        {{ $slot }}
    </div>
</div>
