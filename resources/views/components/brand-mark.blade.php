@props(['class' => 'h-11 w-11'])

<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <rect width="48" height="48" rx="12" fill="#183D32"/>
    <circle cx="24" cy="24" r="17" stroke="#C5A66A" stroke-opacity="0.45" stroke-width="1.25"/>
    <circle cx="31" cy="16" r="2.75" fill="#C5A66A"/>
    <path d="M11 27c3.25 0 3.25-2.25 6.5-2.25S20.75 27 24 27s3.25-2.25 6.5-2.25S33.75 27 37 27" stroke="#C5A66A" stroke-width="2" stroke-linecap="round"/>
    <path d="M11 32.5c3.25 0 3.25-2.25 6.5-2.25s3.25 2.25 6.5 2.25 3.25-2.25 6.5-2.25 3.25 2.25 6.5 2.25" stroke="#F4F2EB" stroke-opacity="0.8" stroke-width="2" stroke-linecap="round"/>
</svg>
