@props(['url'])
{{-- Every email uses this header. The name stays as text because many mail apps hide images until asked. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset(config('brand.email_logo')) }}" alt="" width="89" height="80" style="display: block; width: 89px; height: 80px; margin: 0 auto 12px;">
{!! $slot !!}
</a>
</td>
</tr>
