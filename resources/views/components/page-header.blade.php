{{--
    The title of a page (#2515): its one <h1>, in one style, with what sits
    beside and under it.

        <x-page-header title="Tags">Browse genres and keyword tags.</x-page-header>
        <x-page-header title="Roles">
            <x-slot:actions><x-ui.button href="...">Add Role</x-ui.button></x-slot:actions>
        </x-page-header>

    title    string  the heading, as plain text. A heading with markup or a
                     variable in it is the `title` slot instead.
    record   bool    the page is one event, series, artist, venue or tag and the
                     title is its name: a size larger from a tablet up, and its
                     actions stay beside it on a phone

    The title is 24px on a phone and 30px from 640px up (36px from 768px for a record).
    center   bool    centred, for a page that is one centred column (sign in, radar)
    flush    bool    no space under it, where the parent already spaces its
                     children (`space-y-6`, `gap-6`)

    Default slot: what goes under the title, usually one line (may be left out).
    `above` slot: a "back to" link over the title.
    `crumbs` slot: what a list is narrowed to, on the title's line ("/ Techno").
    `actions` slot: buttons and links, to the right of the title where there is
                    room and under it where there isn't.

    The title is the text colour, not the link colour: the crumbs beside it are links.
--}}
@props(['title' => null, 'record' => false, 'center' => false, 'flush' => false])
<header {{ $attributes->class([
    'flex justify-between gap-x-4 gap-y-3',
    'items-start',
    'flex-wrap' => !$record,
    $record ? 'mb-4' : 'mb-6' => !$flush,
    'text-center' => $center,
]) }} data-page-header>
    <div @class(['min-w-0', 'w-full' => $center])>
        @isset($above)
        <div class="mb-2 text-sm">{{ $above }}</div>
        @endisset
        <div @class(['font-bold text-foreground break-words', $record ? 'text-2xl sm:text-3xl md:text-4xl' : 'text-2xl sm:text-3xl'])><h1 class="inline">{{ $title }}</h1>@isset($crumbs) {{ $crumbs }}@endisset</div>
        @if ($slot->hasActualContent())
        <div class="mt-2 text-muted-foreground">{{ $slot }}</div>
        @endif
    </div>
    @isset($actions)
    <div @class(['flex items-center gap-2', 'flex-wrap' => !$record, 'shrink-0' => $record])>{{ $actions }}</div>
    @endisset
</header>
