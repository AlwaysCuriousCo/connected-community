@props(['person' => null])

{{-- Somebody's name, linked to their profile for viewers who may see it. --}}
@php($url = $person?->profileUrl(auth()->user()))
@if ($url)
    <a href="{{ $url }}" {{ $attributes->class('hover:underline') }}>{{ $person->name }}</a>
@else
    <span {{ $attributes }}>{{ $person->name ?? 'A former member' }}</span>
@endif
