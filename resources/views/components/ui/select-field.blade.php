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
        // Route::has guard: just after a deploy the compiled route cache can still lack the
        // recently-added filter-options route (#2593). This select renders on the events,
        // entities and series list pages, so an unguarded route() turned that short window
        // into site-wide fatals ("Route [filter-options] not defined", EVENTREPO-10J). Skip
        // the lazy-load URL until the route resolves; the select still renders with its blank
        // and selected options, so the page loads. Mirrors the pending-action.start
        // (EVENTREPO-10E) and poster-link (EVENTREPO-107) guards.
        if (Route::has('filter-options')) {
            $attributes = $attributes->merge(['data-options-url' => route('filter-options', explode('/', $load))]);
        }
    }
@endphp
<select name="{{ $name }}" {{ $attributes }}>
    @foreach ($options as $optionValue => $optionLabel)
        <option value="{{ $optionValue }}" @selected(in_array((string) $optionValue, $selectedValues, true))>{{ $optionLabel }}</option>
    @endforeach
</select>
