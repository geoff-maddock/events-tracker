{{--
    The list/grid switch for a page of cards (#2512): compact rows or the grid
    with pictures. Put one wherever event, series or entity cards are listed;
    every switch on the page, and every list of cards on the site, follows the
    choice (resources/assets/js/card-media.js).

        <x-card-view-switch class="ml-auto" />
--}}
<div {{ $attributes->class(['card-view-switch-tw inline-flex shrink-0 rounded-md border border-border overflow-hidden text-base font-normal']) }} role="group" aria-label="Show as">
	<button type="button" data-card-view-set="list" aria-pressed="false" title="Compact list" class="px-3 py-1.5 text-muted-foreground hover:bg-accent transition-colors">
		<i class="bi bi-list-ul" aria-hidden="true"></i><span class="sr-only">Compact list</span>
	</button>
	<button type="button" data-card-view-set="grid" aria-pressed="false" title="Grid with pictures" class="px-3 py-1.5 text-muted-foreground hover:bg-accent transition-colors border-l border-border">
		<i class="bi bi-grid" aria-hidden="true"></i><span class="sr-only">Grid with pictures</span>
	</button>
</div>
