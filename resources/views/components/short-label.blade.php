{{--
    A button's label that is one word on a phone, so a row of buttons stays on
    one line there, and the full label from 640px up. Screen readers always get
    the full one. The short word should start the full label, or be in it, so
    that what is seen and what is read out match.

        <i class="bi bi-plus-lg mr-2" aria-hidden="true"></i><x-short-label short="Add">Add Event</x-short-label>
--}}
@props(['short'])
<span class="sm:hidden" aria-hidden="true">{{ $short }}</span><span {{ $attributes->class('max-sm:sr-only') }}>{{ $slot }}</span>
