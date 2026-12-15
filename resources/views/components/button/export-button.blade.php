@props([
    'action' => '#',
    'method' => 'GET',
    'type' => 'submit',
    'label' => 'Export Excel',
    'show' => true,
    'params' => [],
    'hiddenFields' => [],
    'buttonClass' => '',
    'ariaLabel' => 'Export report',
])

@php
    $buttonClasses = 'inline-flex items-center gap-2 rounded-md px-4 py-1.5 text-sm font-semibold shadow-sm transition duration-200 hover:border-success-300 hover:text-success-400 dark:hover:border-success-300 dark:hover:text-success-300';
    $isButton = strtolower($type) === 'button';
    $resolvedButtonClass = trim($buttonClasses . ' ' . $buttonClass);
    $normalizedMethod = strtoupper($method);
    $formMethod = in_array($normalizedMethod, ['GET', 'POST'], true) ? $normalizedMethod : 'POST';

    $renderHiddenInput = function ($name, $value) use (&$renderHiddenInput) {
        if (is_array($value)) {
            $isList = array_is_list($value);

            foreach ($value as $nestedKey => $nestedValue) {
                $nextName = $name . ($isList ? '[]' : '[' . $nestedKey . ']');
                $renderHiddenInput($nextName, $nestedValue);
            }

            return;
        }

        echo '<input type="hidden" name="' . e($name) . '" value="' . e((string) $value) . '">';
    };
@endphp

@if ($show)
    @if (!$isButton)
        <form method="{{ $formMethod }}" action="{{ $action }}" {{ $attributes->class(['inline-flex']) }}>
            @if ($formMethod !== 'GET')
                @csrf
            @endif

            @if (!in_array($normalizedMethod, ['GET', 'POST'], true))
                @method($normalizedMethod)
            @endif

            @foreach ($params as $key => $value)
                @php
                    $renderHiddenInput($key, $value);
                @endphp
            @endforeach

            @foreach ($hiddenFields as $key => $value)
                @php
                    $renderHiddenInput($key, $value);
                @endphp
            @endforeach

            {{ $slot }}
    @endif

    <button
        type="{{ $isButton ? 'button' : 'submit' }}"
        @if ($isButton)
            {{ $attributes->merge(['class' => $resolvedButtonClass, 'aria-label' => $ariaLabel]) }}
        @else
            class="{{ $resolvedButtonClass }}"
            aria-label="{{ $ariaLabel }}"
        @endif
    >
        <span class="inline-flex items-center justify-center text-current">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16" />
            </svg>
        </span>

        <span class="text-sm font-semibold">
            {{ $label }}
        </span>
    </button>

    @if (!$isButton)
        </form>
    @endif
@endif
