@props(['event'])

@if ($event->locationVisibleTo(auth()->user())){{ $event->location->name }}@else{{ auth()->guest() ? 'Sign in to see the location' : 'Location shown to members' }}@endif
