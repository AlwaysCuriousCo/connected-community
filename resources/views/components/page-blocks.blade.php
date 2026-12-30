@props(['page', 'blocks' => null, 'editable' => false])
<div class="space-y-8">
    @foreach ($blocks ?? $page->blocks ?? [] as $block)
        @php($key = $editable ? ($block['data']['key'] ?? null) : null)
        @if ($key)
            {{-- The pencil opens this block in App\Livewire\PageEditor. --}}
            <div id="block-{{ $key }}" class="group/block relative rounded-lg outline-offset-4 outline-brand-400 has-[>button:hover]:outline-2 has-[>button:focus-visible]:outline-2">
        @endif
        @includeIf('pages.blocks.'.$block['type'], ['page' => $page, 'data' => $block['data'] ?? [], 'first' => $loop->first && $blocks === null, 'editable' => $editable])
        @if ($key)
                {{-- Sections take the left corner, so their pencil never covers a block's inside them. --}}
                <button
                    type="button"
                    x-data
                    x-on:click="$dispatch('edit-block', { key: @js($key) })"
                    aria-label="Edit {{ str($block['type'])->headline()->lower() }}"
                    title="Edit {{ str($block['type'])->headline()->lower() }}"
                    class="{{ $block['type'] === 'section' ? '-start-3' : '-end-3' }} absolute -top-3 z-10 flex size-8 cursor-pointer items-center justify-center rounded-full bg-brand-600 text-white opacity-0 shadow transition group-hover/block:opacity-100 hover:bg-brand-700 focus-visible:opacity-100 pointer-coarse:opacity-100 print:hidden"
                >
                    <flux:icon.pencil variant="micro" />
                </button>
            </div>
        @endif
    @endforeach
</div>
