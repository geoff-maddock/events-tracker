{{--
    A plant draped over a corner or edge at the place's point, hanging to its
    side and swaying from where it holds on: $x a hang Placement. The art hangs
    from (0, 0) to the right in a 70 × 100 box from y = −15; a left side
    mirrors it.
--}}
@php
	$at = $x->place;
	$mirror = $at->side === 'left' ? ' scale(-1 1)' : '';
@endphp
<g transform="translate({{ round($at->x, 2) }} {{ round($at->y, 2) }}) rotate({{ round($at->turn, 2) }}) scale({{ round($x->size / 100, 3) }}){{ $mirror }}">
	<g class="pm-sway pm-sway-root" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay) }}">
		@include('posters.extras.art.' . $x->motif)
	</g>
</g>
