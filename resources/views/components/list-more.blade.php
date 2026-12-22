{{--
    Loads the next page of a list as its end scrolls near (#2592).
    Put it right after a paginated list, and mark the element whose children
    are the rows:

        <div class="event-grid-tw" data-list-items="{{ $listState ?? '' }}">
            @foreach ($events as $event) … @endforeach
        </div>
        <x-list-more :paginator="$events" />

    The script (resources/assets/js/infinite-list.js) fetches the next page's
    address, takes the rows out of it and adds them to this list. It hides the
    page links ([data-list-pages]) this replaces; without the script this shows
    nothing and the page links do the job.

    A list that isn't a paginator (the home page's days) passes the address of
    what follows instead: <x-list-more :next="$url" />, null at the end.

    $listState comes from finishList(): it tells the script that another tab has
    changed the list's filters or order. A list whose address holds all of that
    leaves the attribute empty. One such list to a page.

    A heading the view prints only when it changes (a month, a day) starts over
    on each page: mark it data-list-heading, and a repeat is dropped.
--}}
@props(['paginator' => null, 'next' => null])
@if ($paginator === null || $paginator->hasPages())
<div hidden {{ $attributes->class(['mt-6 flex flex-col items-center gap-2 text-sm text-muted-foreground']) }} data-list-more
	data-next="{{ $paginator ? $paginator->nextPageUrl() : $next }}" data-page="{{ $paginator?->currentPage() ?? 1 }}"
	@if ($paginator) data-to="{{ number_format($paginator->lastItem() ?? 0) }}" @endif @if ($paginator && method_exists($paginator, 'total')) data-total="{{ number_format($paginator->total()) }}" @endif>
	<p data-list-more-error hidden class="text-destructive"></p>
	<x-ui.button type="button" variant="outline" class="min-h-11 px-6" data-list-more-button>Load more</x-ui.button>
	<p data-list-more-end hidden tabindex="-1" class="focus:outline-none">End of list</p>
	<p data-list-more-status role="status" class="sr-only"></p>
</div>
@endif
