@props(['class' => 'h-11 w-11'])

<img
    {{ $attributes->merge(['class' => 'rounded-full p-1 object-contain '.$class]) }}
    style="border: 2px solid #d3b982;"
    src="{{ asset('images/penro_logo.png') }}"
    alt="PENRO logo" />