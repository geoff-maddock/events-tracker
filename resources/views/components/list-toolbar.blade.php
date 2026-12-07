{{--
    The bar above (and below) a list: the result count, the per-page, sort and
    direction selects, and the nearby page links (#2410).

    <x-list-toolbar :paginator="$things ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'things.name'" :direction="$direction ?? 'asc'"
        :limit-options="$limitOptions" :sort-options="$sortOptions" :direction-options="$directionOptions" />

    The selects submit on change (the .auto-submit handler in custom.js). Values
    that must travel with them (a search, the filters of a GET-filtered list) go
    in :carry as input name => value.
--}}
@props([
    'paginator' => null,
    'limit',
    'sort',
    'direction',
    'limitOptions',
    'sortOptions',
    'directionOptions',
    'carry' => [],
    // names the list for screen readers, where the cards' headings would otherwise follow the page title directly; on the first toolbar only
    'heading' => null,
    // offer the list/grid switch for a page of cards (card-media.js); on the first toolbar only
    'viewSwitch' => false,
])
@if($heading)
<h2 class="sr-only">{{ $heading }}</h2>
@endif
<div class="flex flex-wrap items-center gap-4 mb-6">
	<div class="text-sm text-muted-foreground w-full sm:w-auto">
		@if($paginator)
		Showing {{ $paginator->firstItem() ?? 0 }} to {{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} results
		@endif
	</div>

	<div class="flex items-center justify-center gap-4 w-full sm:flex-1">
		<form action="{{ url()->current() }}" method="GET" class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full sm:w-auto">
			@foreach($carry as $name => $value)
			<input type="hidden" name="{{ $name }}" value="{{ $value }}">
			@endforeach
			<select name="limit" aria-label="Results per page" class="form-select-tw text-sm py-1.5 px-3 auto-submit flex-1 sm:flex-initial sm:max-w-[120px] min-w-0">
				@foreach($limitOptions as $value => $label)
				<option value="{{ $value }}" {{ $limit == $value ? 'selected' : '' }}>{{ $label }}</option>
				@endforeach
			</select>
			<span class="text-muted-foreground text-sm hidden sm:inline">Sort by:</span>
			<select name="sort" aria-label="Sort by" class="form-select-tw text-sm py-1.5 px-3 auto-submit flex-1 sm:flex-initial sm:max-w-[160px] min-w-0">
				@foreach($sortOptions as $value => $label)
				<option value="{{ $value }}" {{ $sort == $value ? 'selected' : '' }}>{{ $label }}</option>
				@endforeach
			</select>
			<select name="direction" aria-label="Sort direction" class="form-select-tw text-sm py-1.5 px-3 auto-submit flex-1 sm:flex-initial sm:max-w-[140px] min-w-0">
				@foreach($directionOptions as $value => $label)
				<option value="{{ $value }}" {{ $direction == $value ? 'selected' : '' }}>{{ $label }}</option>
				@endforeach
			</select>
		</form>
	</div>

	@if($viewSwitch)
	<div class="card-view-switch-tw inline-flex rounded-md border border-border overflow-hidden" role="group" aria-label="Show as">
		<button type="button" data-card-view-set="list" aria-pressed="false" title="Compact list" class="px-3 py-1.5 text-muted-foreground hover:bg-accent transition-colors">
			<i class="bi bi-list-ul" aria-hidden="true"></i><span class="sr-only">Compact list</span>
		</button>
		<button type="button" data-card-view-set="grid" aria-pressed="false" title="Grid with pictures" class="px-3 py-1.5 text-muted-foreground hover:bg-accent transition-colors border-l border-border">
			<i class="bi bi-grid" aria-hidden="true"></i><span class="sr-only">Grid with pictures</span>
		</button>
	</div>
	@endif

	@if($paginator && $paginator->hasPages())
	<nav aria-label="Pages" class="flex items-center justify-center sm:justify-end gap-1 w-full sm:w-auto">
		@foreach($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
		<a href="{{ $url }}" @if($page == $paginator->currentPage()) aria-current="page" @endif class="px-2 sm:px-3 py-1 rounded {{ $page == $paginator->currentPage() ? 'bg-accent text-foreground border border-primary' : 'text-muted-foreground hover:bg-card' }}">{{ $page }}</a>
		@endforeach
	</nav>
	@endif
</div>
