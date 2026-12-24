@php
    $selectedValues = collect(request($name, []))
        ->flatten()
        ->filter(fn($value) => filled($value))
        ->map(fn($value) => (string) $value)
        ->all();
        
@endphp

@props([
    'name',
    'label',
    'options',
    'id' => null,
    'subtypeField' => null,
])

<div class="flex flex-col gap-2">
    <label class="text-sm font-medium text-bgray-700 dark:text-bgray-50">
        {{ $label }}
    </label>
    <select name="{{ $name }}[]" class="tom-select-multiple w-full" multiple data-sort="0" id="{{ $id }}" {{ $attributes }}>
        <option value="">Select {{ $label }}</option>
        @foreach ($options as $value)
            @php
                $subtype = $subtypeField
                    ? data_get($value, $subtypeField)
                    : ($value->subtype ?? $value->email ?? null);
            @endphp
            <option value="{{ $value->id }}" {{ in_array((string) $value->id, $selectedValues, true) ? 'selected' : '' }} @if(!empty($subtype)) data-subtype="{{ $subtype }}" @endif>
                {{ $value->name }}
            </option>
        @endforeach
    </select>
</div>
