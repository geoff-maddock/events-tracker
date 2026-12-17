{{-- Receipt: a till receipt of the list, one item per event, totalled, with a barcode and a stamp. No photos. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('receipt', $poster);
	$parts = $g->parts();
	$plan = \App\Services\Posters\PosterLayouts::extras('receipt', $poster, $decos ?? [], $g);
	$rows = $g->rows;
	$paperW = $g->paperW;
	$paperH = $g->paperH;
	$bars = $g->bars;
	$ink = $p['cardText'];
	// places are in poster coordinates; the extras drawn inside the receipt's group take its offset and scale back off
	$undo = 'scale('.round(1 / $g->scale, 6).') translate('.round(-$g->offsetX, 1).' '.round(-$g->offsetY, 1).')';
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g transform="translate({{ round($g->offsetX, 1) }} {{ round($g->offsetY, 1) }}) scale({{ round($g->scale, 4) }})">
		@if ($plan->at('paper', 'behind') !== [])
		<g transform="{{ $undo }}">@include('posters.partials.extras', ['at' => $plan->at('paper', 'behind'), 'anim' => $parts['paper']])</g>
		@endif
		<g class="{{ $parts['paper']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['paper']['delay']) }}">
			<g transform="rotate({{ $g::PAPER_TILT }} {{ $paperW / 2 }} {{ $paperH / 2 }})">
				<path d="{{ $g->paper }}" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
				@foreach ($rows as $row)
					@switch($row['t'])
						@case('brand')
						<text x="{{ $paperW / 2 }}" y="{{ $row['y'] }}" text-anchor="middle" class="ph" font-size="52" fill="{{ $ink }}" letter-spacing="2">{{ $row['text'] }}</text>
						@break
						@case('center')
						<text x="{{ $paperW / 2 }}" y="{{ $row['y'] }}" text-anchor="middle" class="pt" font-size="{{ $row['size'] }}" fill="{{ $ink }}">{{ $row['text'] }}</text>
						@break
						@case('rule')
						<line x1="40" y1="{{ $row['y'] }}" x2="{{ $paperW - 40 }}" y2="{{ $row['y'] }}" stroke="{{ $ink }}" stroke-width="3" stroke-dasharray="10 8"/>
						@break
						@case('item')
						@php [$fill] = $p['accents'][$row['n'] % count($p['accents'])]; @endphp
						<rect x="40" y="{{ $row['y'] - 20 }}" width="22" height="22" rx="4" fill="{{ $fill }}" stroke="{{ $ink }}" stroke-width="2"/>
						<text x="76" y="{{ $row['y'] }}" class="pt" font-size="28" fill="{{ $ink }}">{{ $row['left'] }}</text>
						<text x="{{ $paperW - 40 }}" y="{{ $row['y'] }}" text-anchor="end" class="pt" font-size="28" fill="{{ $ink }}">{{ $row['right'] }}</text>
						@break
						@case('name')
						<text x="76" y="{{ $row['y'] }}" class="ph" font-size="31" fill="{{ $ink }}">{{ $row['text'] }}</text>
						@break
						@case('small')
						<text x="76" y="{{ $row['y'] }}" class="pt" font-size="22" fill="{{ $ink }}" opacity=".7">{{ $row['text'] }}</text>
						@break
						@case('pair')
						<text x="40" y="{{ $row['y'] }}" class="pt" font-size="24" fill="{{ $ink }}">{{ $row['left'] }}</text>
						<text x="{{ $paperW - 40 }}" y="{{ $row['y'] }}" text-anchor="end" class="pt" font-size="24" fill="{{ $ink }}">{{ $row['right'] }}</text>
						@break
						@case('total')
						<text x="40" y="{{ $row['y'] }}" class="ph" font-size="34" fill="{{ $ink }}">{{ $row['left'] }}</text>
						<text x="{{ $paperW - 40 }}" y="{{ $row['y'] }}" text-anchor="end" class="ph" font-size="34" fill="{{ $ink }}">{{ $row['right'] }}</text>
						@break
						@case('barcode')
						<g transform="translate({{ ($paperW - 600) / 2 }} {{ $row['y'] }})">
							@foreach ($bars as [$x, $w])
							<rect x="{{ $x }}" width="{{ $w }}" height="64" fill="{{ $ink }}"/>
							@endforeach
						</g>
						@break
					@endswitch
				@endforeach
			</g>
		</g>
		@if ($plan->at('paper', 'on') !== [])
		<g transform="{{ $undo }}">@include('posters.partials.extras', ['at' => $plan->at('paper', 'on'), 'anim' => $parts['paper']])</g>
		@endif
		@if ($plan->at('stamp', 'behind') !== [])
		<g transform="{{ $undo }}">@include('posters.partials.extras', ['at' => $plan->at('stamp', 'behind'), 'anim' => $parts['stamp']])</g>
		@endif
		<g class="{{ $parts['stamp']['class'] }}" style="animation-delay: {{ \App\Services\Posters\Extras\Delay::css($parts['stamp']['delay']) }}">
			<g transform="translate({{ $g::STAMP_X }} {{ $g::STAMP_Y }}) rotate({{ $g::STAMP_TILT }})">
				<circle r="{{ $g::STAMP_R }}" fill="{{ $p['accents'][0][0] }}" stroke="{{ $p['line'] }}" stroke-width="6" filter="url(#poster-shadow)"/>
				<circle r="76" fill="none" stroke="{{ $p['accents'][0][1] }}" stroke-width="3" stroke-dasharray="8 6"/>
				<text y="-4" text-anchor="middle" class="ph" font-size="36" fill="{{ $p['accents'][0][1] }}">GO</text>
				<text y="34" text-anchor="middle" class="ph" font-size="36" fill="{{ $p['accents'][0][1] }}">OUT!</text>
			</g>
		</g>
		@if ($plan->at('stamp', 'on') !== [])
		<g transform="{{ $undo }}">@include('posters.partials.extras', ['at' => $plan->at('stamp', 'on'), 'anim' => $parts['stamp']])</g>
		@endif
	</g>

</svg>
