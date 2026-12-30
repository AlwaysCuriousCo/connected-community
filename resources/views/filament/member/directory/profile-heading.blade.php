<span class="flex items-center gap-4">
    <x-member-avatar :member="$member" class="size-16 text-xl" />
    <span class="min-w-0">
        <span class="block text-xl break-words">{{ $member->name }}</span>
        @if ($member->location)
            <span class="mt-1 flex items-center gap-1 text-sm font-normal text-gray-500 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-map-pin" class="size-4" />
                {{ $member->location }}
            </span>
        @endif
    </span>
</span>
