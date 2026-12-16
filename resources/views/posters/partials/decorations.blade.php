{{--
    The extras the visitor turned on, drawn at a layout's free places:
    $spots is [[x, y, size, turn], ...], the best places first.
--}}
@php $motifs = \App\Services\Posters\PosterDecorations::motifs($decos ?? [], count($spots)); @endphp
@if ($motifs !== [])
<g data-poster-decorations>
	@foreach ($motifs as $i => $name)
		@php [$x, $y, $size, $turn] = $spots[$i]; @endphp
		<g class="pm-pop" style="animation-delay: {{ 2.2 + $i * 0.18 }}s">
			<g transform="translate({{ $x }} {{ $y }}) rotate({{ $turn }}) scale({{ round($size / 100, 3) }})">
				<g class="pm-bob" style="animation-delay: {{ $i * 0.4 }}s" data-motif="{{ $name }}">
					@include('posters.partials.motif', ['name' => $name])
				</g>
			</g>
		</g>
	@endforeach
</g>
@endif
