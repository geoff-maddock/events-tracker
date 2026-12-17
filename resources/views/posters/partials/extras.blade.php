{{--
    The extras planned at one part and layer: $at is the plan's placements
    there, $anim the part's motion (class and delay). They move with the part
    in a sibling group, each entering a little after it lands, the music
    trails last so their notes stay in front of a ring they share a shape with.
--}}
@if ($at !== [])
@php
	$rings = array_values(array_filter($at, fn ($x) => $x->behaviour === 'ring'));
	usort($at, fn ($a, $b) => [$a->behaviour === 'trail', $a->order] <=> [$b->behaviour === 'trail', $b->order]);
@endphp
<g class="{{ $anim['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($anim['delay']) }}">
	@foreach ($at as $x)
	<g data-extra="{{ $x->set }}" data-motif="{{ $x->motif }}" data-motifs="{{ implode(' ', array_unique($x->drawn())) }}">
		@include('posters.extras.' . $x->behaviour, [
			'x' => $x,
			'delay' => $anim['delay'] + 0.5 + $x->order * 0.12,
			'shared' => $x->behaviour === 'trail' && array_filter($rings, fn ($r) => $r->place == $x->place) !== [],
		])
	</g>
	@endforeach
</g>
@endif
