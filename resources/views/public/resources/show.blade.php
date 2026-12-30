<x-layouts.public :title="$resource->title">
    <div class="max-w-3xl space-y-6 py-8">
        <flux:link :href="route('resources.index')" wire:navigate class="text-sm">All resources</flux:link>
        <flux:heading size="xl" level="1">{{ $resource->title }}</flux:heading>
        <x-resource-card :resource="$resource" :show-conversation="false" />
        <livewire:conversation-thread :subject="$resource" />
    </div>
</x-layouts.public>
