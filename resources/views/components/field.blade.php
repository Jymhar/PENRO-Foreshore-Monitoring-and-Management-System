@props(['name', 'label', 'hint' => null, 'required' => false])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-ink-700">
        {{ $label }}
        @if ($required)
            <span class="text-danger-600" aria-hidden="true">*</span>
        @endif
    </label>

    <div class="mt-1.5">
        {{ $slot }}
    </div>

    @if ($hint)
        <p class="mt-1 text-[0.68rem] leading-relaxed text-ink-500">{{ $hint }}</p>
    @endif

    @error($name)
        <p class="mt-1 text-xs font-medium text-danger-600">{{ $message }}</p>
    @enderror
</div>
