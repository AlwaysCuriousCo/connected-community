@php
    $member = $getRecord();
    $photo = $member->getFirstMedia('photos');
@endphp

{{-- Reaches the card's edges, past the padding Filament gives its content. --}}
<div class="-mx-4 -mt-4">
    <div class="h-28 overflow-hidden rounded-t-xl bg-linear-to-br from-primary-500 to-primary-800">
        @if ($photo)
            <img src="{{ route('members.photo', [$member, $photo->id, 'small' => 1]) }}" alt="" loading="lazy" class="size-full object-cover">
        @endif
    </div>
    <x-member-avatar :member="$member" class="relative -mt-10 ms-4 size-20 text-2xl ring-4 ring-white dark:ring-gray-900" />
</div>
