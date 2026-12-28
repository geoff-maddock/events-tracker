@props([
    'hasError' => false,
    'checked' => false,
])
@aware([
    'error' => null,
    'helpText' => null,
    'required' => false,
])

@php
// the tick is a white picture: on the light theme it needs the dark fill behind it to show
$classes = 'h-4 w-4 rounded border border-input bg-transparent checked:bg-primary checked:border-primary dark:checked:bg-transparent text-primary shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50';
if ($hasError) {
    $classes .= ' border-destructive focus-visible:ring-destructive';
}
// what the form group around this control says about it
$state = \App\View\FieldState::attributes($attributes->get('id'), (bool) $hasError, $error, $helpText, $required);
@endphp

<input type="checkbox" @checked($checked) {{ $attributes->merge($state)->merge(['class' => $classes]) }} />
