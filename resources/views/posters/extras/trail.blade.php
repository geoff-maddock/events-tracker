{{--
    Music drifting out of a shape: $x a trail Placement, a piece at each of
    its three pieces(), smaller as they rise, taking turns through the set's
    trail motifs from $x->motif (a note drawn bold, art/notes). When the trail shares its shape with a ring
    ($shared) each piece sits on a soft disc, so it reads in front of the
    ring's pieces. Each rises and fades in turn.
--}}
@php
	$at = $x->place;
	$motifs = \App\Services\Posters\PosterDecorations::SETS[$x->set]['motifs']['trail'] ?? [$x->motif];
	$first = (int) array_search($x->motif, $motifs, true);
	$mirror = $x->flip ? ' scale(-1 1)' : '';
	$scale = $x->size / 100;
@endphp
<g transform="translate({{ round($at->x, 2) }} {{ round($at->y, 2) }}) rotate({{ round($at->turn, 2) }})">
	@foreach ($x->pieces() as $i => $c)
	<g transform="translate({{ round($c['x'] - $at->x, 2) }} {{ round($c['y'] - $at->y, 2) }})">
		<g class="pm-drift" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay + $i * 0.5) }}">
			<g transform="scale({{ round($scale * [1, 0.88, 0.76][$i % 3], 3) }}) rotate({{ [-10, 8, -4][$i % 3] }}){{ $mirror }}">
				@if ($shared)
				<circle r="46" fill="{{ $p['card'] }}" opacity=".8"/>
				@endif
				@php $name = $motifs[($first + $i) % count($motifs)]; @endphp
				@if ($name === 'note')
					@include('posters.extras.art.notes')
				@else
					@include('posters.partials.motif', ['name' => $name])
				@endif
			</g>
		</g>
	</g>
	@endforeach
</g>
