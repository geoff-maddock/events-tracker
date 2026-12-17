{{--
    A plant growing up from a bottom edge, centred on the place's point:
    $x a grow Placement. The art stands on y = 0 in an 80 × 100 box.
--}}
@php
	$at = $x->place;
	$mirror = $x->flip ? ' scale(-1 1)' : '';
@endphp
<g transform="translate({{ round($at->x, 2) }} {{ round($at->y, 2) }}) rotate({{ round($at->turn, 2) }}) scale({{ round($x->size / 100, 3) }}){{ $mirror }}">
	<g class="pm-grow" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay) }}">
		@include('posters.extras.art.' . $x->motif)
	</g>
</g>
