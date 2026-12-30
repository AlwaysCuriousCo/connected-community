@props(['title', 'url', 'description' => null, 'body' => null, 'image' => null])

{{-- Search and link preview tags. Without a description, the start of the body stands in. --}}
@php($description = $description ?: str(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $body))))->squish()->limit(160)->toString())

@if ($description)
    <meta name="description" content="{{ $description }}">
    <meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:title" content="{{ $title }}">
<meta property="og:url" content="{{ $url }}">
<link rel="canonical" href="{{ $url }}">
@if ($image)
    <meta property="og:image" content="{{ $image }}">
@endif
