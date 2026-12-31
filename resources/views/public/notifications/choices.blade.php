<x-layouts.public title="What we email you">
    <form method="POST" action="{{ $user->notificationChoicesUrl() }}" class="max-w-2xl space-y-6 py-8">
        @csrf
        <div class="space-y-2">
            <flux:heading size="xl" level="1">What we email you</flux:heading>
            <flux:text>For {{ $user->name }}. Everything also shows under the bell on the site. We always email you about events you signed up for.@if (\App\Enums\Feature::PhoneNotifications->enabled()) Phones where you switched on notifications also show what we email right away.@endif</flux:text>
        </div>

        @if (session('saved'))
            <flux:callout variant="success" icon="check-circle" heading="Your choices are saved." />
        @endif

        @foreach ($topics as $topic)
            <flux:card>
                <flux:radio.group :name="'choices['.$topic->value.']'" :label="$topic->getLabel()" :description="$topic->description()">
                    @foreach ($topic->choices() as $value => $label)
                        <flux:radio :$value :$label :checked="$user->deliveryFor($topic)->value === $value" />
                    @endforeach
                </flux:radio.group>
            </flux:card>
        @endforeach

        <flux:button type="submit" variant="primary">Save</flux:button>
    </form>
</x-layouts.public>
