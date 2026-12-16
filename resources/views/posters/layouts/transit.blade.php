{{-- Transit map: a line roundel and title, one line drawn down the poster with a stop per event (date on the left, name and flyer on the right) and a train riding it, ending at the terminal. --}}
@php
	$count = count($poster->featured);
	$rowH = max(172, min(260, intdiv(880, max(1, $count))));
	$top = 312 + intdiv(880 - $count * $rowH, 2);
	$lineX = 222;
	$lineTop = 284;
	$footY = 1210;
	$title = \Illuminate\Support\Str::limit(mb_strtoupper($poster->title), 20);
	$titleSize = mb_strlen($title) <= 12 ? 72 : (mb_strlen($title) <= 16 ? 58 : 46);
	[$lineFill, $onLine] = $p['accents'][0];
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g class="pm-slam" style="animation-delay: .1s">
		<rect x="60" y="50" width="960" height="200" rx="20" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<text x="262" y="118" class="ph" font-size="28" fill="{{ $p['highlight'] }}" letter-spacing="6">{{ mb_strtoupper($poster->kicker) }}</text>
		@if ($poster->range !== '')
		<text x="990" y="118" text-anchor="end" class="ph" font-size="26" fill="{{ $p['highlight'] }}">{{ mb_strtoupper($poster->range) }}</text>
		@endif
		<text x="258" y="{{ $titleSize > 60 ? 204 : 198 }}" class="ph" font-size="{{ $titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $title }}</text>
	</g>
	<g class="pm-pop" style="animation-delay: .5s">
		<g transform="translate(160 150)">
			<circle r="72" fill="{{ $lineFill }}" stroke="{{ $p['line'] }}" stroke-width="6"/>
			<text y="14" text-anchor="middle" class="ph" font-size="{{ $poster->total > 99 ? 44 : 60 }}" fill="{{ $onLine }}">{{ $poster->total }}</text>
			<text y="44" text-anchor="middle" class="ph" font-size="18" fill="{{ $onLine }}" letter-spacing="2">STOPS</text>
		</g>
	</g>

	<path d="M{{ $lineX }} {{ $lineTop }} V{{ $footY + 50 }}" pathLength="1" stroke-dasharray="1" class="pm-draw" style="animation-delay: .5s" stroke="{{ $p['line'] }}" stroke-width="40" stroke-linecap="round" fill="none"/>
	<path d="M{{ $lineX }} {{ $lineTop }} V{{ $footY + 50 }}" pathLength="1" stroke-dasharray="1" class="pm-draw" style="animation-delay: .5s" stroke="{{ $lineFill }}" stroke-width="28" stroke-linecap="round" fill="none"/>

	@foreach ($poster->featured as $n => $event)
		@php
			$cy = $top + $n * $rowH + intdiv($rowH, 2);
			$lines = $event['lines'];
			$L = count($lines);
			$fs = [1 => 40, 2 => 32, 3 => 26][$L];
			$lh = (int) round($fs * 1.15);
			$first = (int) round($cy - ($L * $lh + 34) / 2 + $fs * 0.85);
			$meta = implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']]));
			$textRight = $event['photo'] ? 856 : 1010;
			$delay = 1.4 + $n * 0.25;
		@endphp
		<g class="pm-slide-left" style="animation-delay: {{ $delay }}s">
			<text x="176" y="{{ $cy - 22 }}" text-anchor="end" class="ph" font-size="22" fill="{{ $p['ink'] }}" opacity=".75">{{ $event['dow'] }}</text>
			<text x="176" y="{{ $cy + 26 }}" text-anchor="end" class="ph" font-size="50" fill="{{ $p['ink'] }}" letter-spacing="-2">{{ $event['day'] }}</text>
			<text x="176" y="{{ $cy + 50 }}" text-anchor="end" class="ph" font-size="18" fill="{{ $p['ink'] }}" opacity=".75" letter-spacing="2">{{ $event['month'] }}</text>
		</g>
		<g class="pm-pop" style="animation-delay: {{ $delay }}s">
			<circle cx="{{ $lineX }}" cy="{{ $cy }}" r="25" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="8"/>
		</g>
		<g class="pm-slide" style="animation-delay: {{ $delay + 0.1 }}s">
			@foreach ($lines as $k => $line)
			@php $squeeze = mb_strlen($line) * $fs * 0.8 > $textRight - 276; @endphp
			<text x="276" y="{{ $first + $k * $lh }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['ink'] }}" letter-spacing="-1" @if ($squeeze) textLength="{{ $textRight - 276 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
			@endforeach
			@if ($meta !== '')
			<text x="278" y="{{ $first + ($L - 1) * $lh + 36 }}" class="pb" font-size="24" fill="{{ $p['ink'] }}" opacity=".75">{{ $meta }}</text>
			@endif
			@if ($event['photo'])
			<g transform="rotate({{ $n % 2 === 0 ? 3 : -3 }} 942 {{ $cy }})">
				<rect x="876" y="{{ $cy - 66 }}" width="132" height="132" rx="10" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4" filter="url(#poster-shadow)"/>
				<image href="{{ $event['photo'] }}" x="882" y="{{ $cy - 60 }}" width="120" height="120" preserveAspectRatio="xMidYMid slice"/>
			</g>
			@endif
		</g>
	@endforeach

	<g class="pm-ride" style="--ride: {{ $footY - $lineTop - 40 }}px">
		<rect x="{{ $lineX - 24 }}" y="{{ $lineTop - 8 }}" width="48" height="76" rx="16" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="5"/>
		<rect x="{{ $lineX - 14 }}" y="{{ $lineTop + 4 }}" width="28" height="20" rx="5" fill="{{ $lineFill }}"/>
		<circle cx="{{ $lineX - 10 }}" cy="{{ $lineTop + 52 }}" r="4" fill="{{ $p['line'] }}"/>
		<circle cx="{{ $lineX + 10 }}" cy="{{ $lineTop + 52 }}" r="4" fill="{{ $p['line'] }}"/>
	</g>

	<g class="pm-rise" style="animation-delay: {{ 1.4 + $count * 0.25 + 0.3 }}s">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="50" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<circle cx="{{ $lineX }}" cy="{{ $footY + 50 }}" r="32" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="9"/>
		<g class="pm-pulse">
			<text x="290" y="{{ $footY + 63 }}" class="ph" font-size="34" fill="{{ $p['footerText'] }}">{{ $poster->more > 0 ? '+' . $poster->more . ' MORE STOPS' : 'END OF THE LINE' }}</text>
		</g>
		<text x="986" y="{{ $footY + 63 }}" text-anchor="end" class="ph" font-size="34" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
	</g>

	@php
		$spots = [[1012, 54, 78, 12], [1030, $footY + 100, 62, 14], [60, 262, 62, -10]];
		for ($k = 1; $k < $count; $k++) {
			$spots[] = [$k % 2 === 1 ? 1046 : 58, $top + $k * $rowH, 54, $k % 2 === 1 ? 10 : -8];
		}
		$spots[] = [960, 280, 56, -8];
		$spots[] = [50, $footY - 8, 58, -10];
	@endphp
	@include('posters.partials.decorations', ['spots' => $spots])
</svg>
