@props(['tone' => 'gray'])
<span {{ $attributes->merge(['class' => 'badge-'.$tone]) }}>{{ $slot }}</span>
