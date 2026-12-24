@props(['name' => '?', 'src' => null])
<span {{ $attributes->merge(['class' => 'avatar']) }} aria-hidden="true">@if ($src)<img src="{{ $src }}" alt="" loading="lazy">@else{{ \App\Support\PersonName::initials($name) }}@endif</span>
