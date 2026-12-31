@props(['event'])

@php($resources = $event->resources()->visibleTo(auth()->user())->with(['media', 'group'])->latest('approved_at')->get())

@if ($resources->isNotEmpty())
    <section class="space-y-3 pt-4">
        <flux:heading size="lg" level="2">Files and links</flux:heading>

        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($resources as $resource)
                <x-resource-card :resource="$resource" :show-event="false" />
            @endforeach
        </div>
    </section>
@endif
