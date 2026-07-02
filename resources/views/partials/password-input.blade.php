@php
    $fieldClass = trim((string) ($fieldClass ?? ''));
    $inputClass = trim((string) ($inputClass ?? ''));
    $buttonClass = trim((string) ($buttonClass ?? ''));
    $showLabel = (string) ($showLabel ?? 'Show password');
    $hideLabel = (string) ($hideLabel ?? 'Hide password');
    $inputAttributes = $inputAttributes ?? [];
    $hasValue = array_key_exists('value', $inputAttributes);
@endphp

<div class="password-toggle-field {{ $fieldClass }}" data-password-toggle-field>
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="password"
        class="{{ trim($inputClass.' password-toggle-input') }}"
        data-password-toggle-input
        @foreach ($inputAttributes as $attribute => $attributeValue)
            @if (is_bool($attributeValue))
                @if ($attributeValue)
                    {{ $attribute }}
                @endif
            @elseif (! is_null($attributeValue))
                {{ $attribute }}="{{ $attributeValue }}"
            @endif
        @endforeach
    >
    <button
        type="button"
        class="password-toggle-button {{ $buttonClass }}"
        data-password-toggle-button
        data-password-toggle-label-show="{{ $showLabel }}"
        data-password-toggle-label-hide="{{ $hideLabel }}"
        aria-label="{{ $showLabel }}"
        aria-pressed="false"
        aria-controls="{{ $id }}"
    >
        <span class="password-toggle-icon" data-password-icon-show aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12Z" />
                <circle cx="12" cy="12" r="3" />
            </svg>
        </span>
        <span class="password-toggle-icon hidden" data-password-icon-hide aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.58 10.58A3 3 0 0 0 9 12a3 3 0 0 0 4.42 2.58" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.88 5.09A10.94 10.94 0 0 1 12 4.5c6 0 9.75 7.5 9.75 7.5a15.27 15.27 0 0 1-4.04 4.82" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.61 6.61C4.52 8.12 3.18 10.6 2.25 12c0 0 3.75 7.5 9.75 7.5a10.9 10.9 0 0 0 4.01-.75" />
            </svg>
        </span>
    </button>
</div>
