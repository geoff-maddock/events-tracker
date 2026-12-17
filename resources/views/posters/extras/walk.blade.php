{{--
    An animal walking along an edge: $x a walk Placement. It stands .2 of its
    size in from the start of the path, walks to .2 short of the end and back,
    with a pause to sit, bobbing only while it steps (pm-step keeps time with pm-walk); mirrored, it starts at the other
    end. The art is side-on, facing right, feet on y = 0, in a 100 box.
--}}
@php
	$s = $x->size;
	$at = $x->place;
	$len = $at->length;
	$start = max(0, min(0.2 * $s, ($len - $s) / 2)) + $s / 2;
	$walk = max(0, $len - 1.4 * $s);
	$mirror = $x->flip ? ' translate(' . round($len, 2) . ' 0) scale(-1 1)' : '';
@endphp
<g transform="translate({{ round($at->x, 2) }} {{ round($at->y, 2) }}) rotate({{ round($at->turn, 2) }}){{ $mirror }}">
	<g class="pm-walk" style="--walk: {{ round($walk, 1) }}px; animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay) }}">
		<g transform="translate({{ round($start, 2) }} 0) scale({{ round($s / 100, 3) }})">
			<g class="pm-step" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($delay) }}">
				@include('posters.extras.art.' . $x->motif)
			</g>
		</g>
	</g>
</g>
