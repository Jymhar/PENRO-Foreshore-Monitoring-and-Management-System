@props(['class' => 'h-11 w-11'])

<img
    {{ $attributes->merge(['class' => $class.' object-contain']) }}
    src="{{ asset('images/penro_logo.png') }}"
    alt="PENRO logo" />