@if (filled($data['url'] ?? null))
<div class="flex justify-center">
    <lottie-player src="{{ $data['url'] }}" loop autoplay
                   style="max-width: {{ (int) ($data['max_width'] ?? 320) }}px; width: 100%;"
                   aria-label="Animation"></lottie-player>
</div>
@once
    @push('scripts')
        <script type="module" src="https://unpkg.com/@lottiefiles/lottie-player@2.0.12/dist/lottie-player.js"></script>
    @endpush
@endonce
@elseif ($editable ?? false)
    <x-block-placeholder icon="sparkles" label="Animation goes here, hidden from visitors" class="mx-auto aspect-square w-full" style="max-width: {{ (int) ($data['max_width'] ?? 320) }}px" />
@endif
