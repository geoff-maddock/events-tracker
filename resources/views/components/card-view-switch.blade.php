{{--
    The view switch for a page of cards (#2512, #2533): compact rows, the grid
    with pictures, or posters, which is small whole flyers, many across, with
    the name, date and venue under each. Put one wherever event, series or
    entity cards are listed; every switch on the page, and every list of cards
    on the site, follows the choice (resources/assets/js/card-media.js).

        <x-card-view-switch class="ml-auto" />

    posters  bool  false on a page with no event cards. Only event cards have a
                   posters view; the others stay a grid, and the grid button
                   shows as chosen there.
    narrow   bool  slimmer buttons, where it shares a phone's row with other links
--}}
@props(['posters' => true, 'narrow' => false])
@php $pad = $narrow ? 'px-2' : 'px-3'; @endphp
<div {{ $attributes->class(['card-view-switch-tw inline-flex shrink-0 rounded-lg border border-border overflow-hidden text-base font-normal']) }} role="group" aria-label="Show as">
	<button type="button" data-card-view-set="list" aria-pressed="false" title="Compact list" class="{{ $pad }} py-1.5 text-muted-foreground hover:bg-accent transition-colors">
		<i class="bi bi-list-ul" aria-hidden="true"></i><span class="sr-only">Compact list</span>
	</button>
	<button type="button" data-card-view-set="grid" aria-pressed="false" title="Grid with pictures" class="{{ $pad }} py-1.5 text-muted-foreground hover:bg-accent transition-colors border-l border-border">
		<i class="bi bi-grid" aria-hidden="true"></i><span class="sr-only">Grid with pictures</span>
	</button>
	@if ($posters)
	<button type="button" data-card-view-set="posters" aria-pressed="false" title="Posters: flyers only, many across" class="{{ $pad }} py-1.5 text-muted-foreground hover:bg-accent transition-colors border-l border-border">
		<i class="bi bi-grid-3x3-gap" aria-hidden="true"></i><span class="sr-only">Posters: flyers only, many across</span>
	</button>
	@endif
</div>
