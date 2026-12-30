<div
    x-on:edit-block.window="$wire.mountAction('editBlock', { key: $event.detail.key })"
    @if (session()->has('edited_block'))
        x-init="document.getElementById(@js('block-'.session('edited_block')))?.scrollIntoView({ block: 'center' })"
    @endif
>
    <div class="mt-6 flex flex-wrap items-center justify-end gap-2 print:hidden">
        <flux:button size="sm" variant="ghost" icon="cog-6-tooth" :href="$settingsUrl">Page settings</flux:button>
        <flux:button size="sm" variant="primary" icon="pencil-square" wire:click="mountAction('editPage')">Edit page</flux:button>
    </div>

    <x-filament-actions::modals />
</div>
