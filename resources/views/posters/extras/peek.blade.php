{{--
    A motif peeping out from behind a part's edge toward the place's side:
    $x a peek Placement, drawn before the part so the part hides the rest.
    The art is drawn peeping up, the edge on y = 0, at most 45 of its 100
    showing; it slides out a little after the part lands.
--}}
@php
	$at = $x->place;
	$towards = ['right' => 90, 'down' => 180, 'left' => -90][$at->side] ?? 0;
	$mirror = $x->flip ? ' scale(-1 1)' : '';
	$own = in_array($x->motif, ['cat-peek', 'monstera'], true);
@endphp
<g transform="translate({{ round($at->x, 2) }} {{ round($at->y, 2) }}) rotate({{ round($at->turn + $towards, 2) }}){{ $mirror }} scale({{ round($x->size / 100, 3) }})">
	<g class="pm-peek" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay) }}">
		@if ($own)
			@include('posters.extras.art.' . $x->motif)
		@else
			<g transform="translate(0 2){{ $x->motif === 'moon' ? ' rotate(90)' : '' }}">@include('posters.partials.motif', ['name' => $x->motif])</g>
		@endif
	</g>
</g>
