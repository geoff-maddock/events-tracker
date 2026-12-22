@props([
    'name',
    'options' => [],
    'selected' => null,
    // "venues/slug": send only the blank and selected options; custom.js fetches the
    // rest of that list when the dropdown is opened (#2593). Needs the select2 class.
    'load' => null,
])
@php
    // Native filter / multi-select field (replaces the old form-select helper). Renders a <select> with one <option>
    // per $options entry (value => label), marking $selected (single value or
    // array) as selected. Any extra attributes (id, class, multiple, data-*)
    // pass straight through so JS hooks (select2, .auto-submit) are preserved.
    $selectedValues = array_map('strval', is_array($selected) ? $selected : (is_null($selected) ? [] : [$selected]));

    if ($load) {
        $options = array_filter(
            $options,
            fn ($value) => (string) $value === '' || in_array((string) $value, $selectedValues, true),
            ARRAY_FILTER_USE_KEY
        );
        $attributes = $attributes->merge(['data-options-url' => route('filter-options', explode('/', $load))]);
    }
@endphp
<select name="{{ $name }}" {{ $attributes }}>
    @foreach ($options as $optionValue => $optionLabel)
        <option value="{{ $optionValue }}" @selected(in_array((string) $optionValue, $selectedValues, true))>{{ $optionLabel }}</option>
    @endforeach
</select>
