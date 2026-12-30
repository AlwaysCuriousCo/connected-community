{{-- Drawn here, because Filament's default avatars send each person's name to a third-party service. --}}
@props(['member'])

@if ($photo = $member->getFilamentAvatarUrl())
    <img src="{{ $photo }}" alt="" {{ $attributes->class('shrink-0 rounded-full object-cover') }}>
@else
    <span aria-hidden="true" {{ $attributes->class('flex shrink-0 items-center justify-center rounded-full bg-primary-100 font-semibold text-primary-700 dark:bg-primary-900 dark:text-primary-200') }}>
        {{ str($member->name)->squish()->explode(' ')->map(fn (string $word): string => mb_substr($word, 0, 1))->pipe(fn ($letters) => $letters->take(1)->merge($letters->skip(1)->take(-1)))->implode('') }}
    </span>
@endif
