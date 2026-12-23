{{--
    The bar above (and below) a list: the result count, the per-page, sort and
    direction selects, and the nearby page links (#2410).

    <x-list-toolbar :paginator="$things ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'things.name'" :direction="$direction ?? 'asc'"
        :limit-options="$limitOptions" :sort-options="$sortOptions" :direction-options="$directionOptions" />

    One line from 1024px up: the count on the left, then the per-page select,
    the order select, the list/grid switch and the page links on the right.

    The order select is the sort field and its direction in one, in plain words
    ("Soonest first", "Name A–Z"); it fills the form's sort and direction inputs
    and submits (resources/assets/js/list-toolbar.js). The per-page select
    submits on change (the .auto-submit handler in custom.js). Values that must
    travel with them (a search, the filters of a GET-filtered list) go in :carry
    as input name => value. :direction-options is no longer read. A class
    (mt-6 under a list that has no bottom margin) goes on the bar.
--}}
@props([
    'paginator' => null,
    'limit',
    'sort',
    'direction',
    'limitOptions',
    'sortOptions',
    'directionOptions' => [],
    'carry' => [],
    // names the list for screen readers, where the cards' headings would otherwise follow the page title directly; on the first toolbar only
    'heading' => null,
    // offer the list/grid switch for a page of cards (card-media.js); on the first toolbar only
    'viewSwitch' => false,
    'posters' => true,
])
@php
    // "Start At" + "asc" says less than "Soonest first": name each order by what comes first
    $kind = function (string $field): string {
        $column = \Illuminate\Support\Str::afterLast($field, '.');

        return match (true) {
            $column === 'start_at' => 'start',
            $column === 'created_at' => 'created',
            $column === 'updated_at' => 'updated',
            str_ends_with($column, '_at') || $column === 'last_active' => 'date',
            str_ends_with($column, '_count') || str_ends_with($column, '_score') || $column === 'popularity' => 'popularity',
            in_array($column, ['level', 'rating', 'attending', 'id'], true) => 'number',
            default => 'text',
        };
    };
    $orderLabel = fn (string $field, string $label, string $dir): string => match ($kind($field)) {
        'start' => $dir === 'asc' ? 'Soonest first' : 'Latest first',
        'created' => $dir === 'desc' ? 'Recently added' : 'Oldest added',
        'updated' => $dir === 'desc' ? 'Recently updated' : 'Oldest update first',
        'date' => $label.': '.($dir === 'desc' ? 'newest first' : 'oldest first'),
        'popularity' => $dir === 'desc' ? 'Most popular' : 'Least popular',
        'number' => $label.': '.($dir === 'desc' ? 'high to low' : 'low to high'),
        default => $label.' '.($dir === 'asc' ? 'A–Z' : 'Z–A'),
    };
    // what a visitor most likely wants first: soonest events, newest of any other date, the most popular, names A–Z
    $firstDirection = fn (string $field): string => in_array($kind($field), ['created', 'updated', 'date', 'popularity'], true) ? 'desc' : 'asc';
    $direction = strtolower((string) $direction) === 'asc' ? 'asc' : 'desc';
    $current = $sort.'|'.$direction;
    // a sort the page applies but doesn't offer (a default) still shows as selected
    $known = array_key_exists($sort, $sortOptions);
@endphp
@if($heading)
<h2 class="sr-only">{{ $heading }}</h2>
@endif
<div {{ $attributes->class(['flex flex-wrap items-center gap-x-2 gap-y-3 mb-6']) }}>
	<div class="text-sm text-muted-foreground w-full lg:w-auto lg:mr-auto whitespace-nowrap">
		@if($paginator)
		<span class="sr-only">Showing</span> {{ number_format($paginator->firstItem() ?? 0) }}–<span data-list-to>{{ number_format($paginator->lastItem() ?? 0) }}</span> of {{ number_format($paginator->total()) }}<span class="sr-only"> results</span>
		@endif
	</div>

	<form action="{{ url()->current() }}" method="GET" class="flex items-center gap-2 flex-1 lg:flex-initial min-w-0" data-list-toolbar data-turbo="true">
		@foreach($carry as $name => $value)
		<input type="hidden" name="{{ $name }}" value="{{ $value }}">
		@endforeach
		<input type="hidden" name="sort" value="{{ $sort }}">
		<input type="hidden" name="direction" value="{{ $direction }}">
		<select name="limit" aria-label="Results per page" class="form-select-tw text-sm py-1.5 pl-3 pr-7 w-auto auto-submit">
			@foreach($limitOptions as $value => $label)
			<option value="{{ $value }}" {{ $limit == $value ? 'selected' : '' }}>{{ $label }} / page</option>
			@endforeach
		</select>
		<select aria-label="Order" data-list-order class="form-select-tw text-sm py-1.5 pl-3 pr-7 w-auto min-w-0 flex-1 lg:flex-initial">
			@unless($known)
			<option value="{{ $current }}" selected>Default order</option>
			@endunless
			@foreach($sortOptions as $field => $label)
				@foreach([$firstDirection($field), $firstDirection($field) === 'asc' ? 'desc' : 'asc'] as $dir)
				<option value="{{ $field }}|{{ $dir }}" {{ $current === $field.'|'.$dir ? 'selected' : '' }}>{{ $orderLabel($field, $label, $dir) }}</option>
				@endforeach
			@endforeach
		</select>
	</form>

	@if($viewSwitch)
	<x-card-view-switch :posters="$posters" />
	@endif

	@if($paginator && $paginator->hasPages())
	<nav aria-label="Pages" data-list-pages class="flex items-center justify-center lg:justify-end gap-0.5 w-full lg:w-auto">
		@if($paginator->onFirstPage())
		<span class="px-1 py-1 text-muted-foreground/40" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
		@else
		<a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page" class="px-1 py-1 rounded-lg text-muted-foreground hover:bg-card hover:text-foreground"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
		@endif
		@foreach($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
		<a href="{{ $url }}" @if($page == $paginator->currentPage()) aria-current="page" @endif class="px-2 py-1 rounded-lg {{ abs($page - $paginator->currentPage()) > 1 ? 'hidden xl:inline' : '' }} {{ $page == $paginator->currentPage() ? 'bg-accent text-foreground border border-primary' : 'text-muted-foreground hover:bg-card' }}">{{ $page }}</a>
		@endforeach
		@if($paginator->hasMorePages())
		<a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page" class="px-1 py-1 rounded-lg text-muted-foreground hover:bg-card hover:text-foreground"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
		@else
		<span class="px-1 py-1 text-muted-foreground/40" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
		@endif
	</nav>
	@endif
</div>
