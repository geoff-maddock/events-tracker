{{--
    Fruit or sparkles going round a shape: $x a ring Placement. A piece at
    each of its pieces() (those the planner kept), taking turns through the
    set's ring motifs from $x->motif, every other one a little smaller and
    tilted. They pop in in order, then sparkles twinkle and fruit sways.
--}}
@php
	$at = $x->place;
	$motifs = \App\Services\Posters\PosterDecorations::SETS[$x->set]['motifs']['ring'] ?? [$x->motif];
	$first = (int) array_search($x->motif, $motifs, true);
	$then = $x->set === 'fruit' ? 'pm-sway' : 'pm-twinkle';
	$scale = $x->size / 100;
@endphp
<g transform="translate({{ round($at->x, 2) }} {{ round($at->y, 2) }}) rotate({{ round($at->turn, 2) }})">
	@foreach ($x->pieces() as $i => $c)
	<g transform="translate({{ round($c['x'] - $at->x, 2) }} {{ round($c['y'] - $at->y, 2) }})">
		<g class="pm-pop" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay + $i * 0.08) }}">
			<g transform="scale({{ round($scale * ($i % 2 ? 0.82 : 1), 3) }}) rotate({{ $i % 2 ? 14 : -8 }})">
				<g class="{{ $then }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($i * 0.2) }}">
					@include('posters.partials.motif', ['name' => $motifs[($first + $i) % count($motifs)]])
				</g>
			</g>
		</g>
	</g>
	@endforeach
</g>
