{{-- Sticker wall: a tilted header, a sticker with the count, a row per event (flyer, date block, name) and a closing bar. --}}
@php
	$count = count($poster->featured);
	$rowH = 178;
	$top = 300 + intdiv(890 - $count * $rowH, 2);
	$big = $poster->range !== '' ? mb_strtoupper($poster->range) : 'COMING UP';
	$bigSize = mb_strlen($big) <= 9 ? 96 : (mb_strlen($big) <= 12 ? 76 : 60);
	$footY = $top + $count * $rowH + 30;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g class="pm-slam" style="animation-delay: .1s">
		<g transform="rotate(-2 540 130)">
			<rect x="60" y="48" width="960" height="188" rx="18" fill="{{ $p['panel'] }}"/>
			<text x="100" y="118" class="ph" font-size="40" fill="{{ $p['highlight'] }}" letter-spacing="4">{{ \Illuminate\Support\Str::limit(mb_strtoupper($poster->title), 30) }}</text>
			<text x="96" y="208" class="ph" font-size="{{ $bigSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $big }}</text>
		</g>
	</g>

	<g class="pm-pop" style="animation-delay: .6s">
		<g transform="translate(918 150) rotate(12)">
			<g class="pm-spin">
				<circle r="82" fill="{{ $p['accents'][0][0] }}" stroke="{{ $p['line'] }}" stroke-width="6"/>
				<text y="6" text-anchor="middle" class="ph" font-size="{{ $poster->total > 99 ? 44 : 58 }}" fill="{{ $p['accents'][0][1] }}">{{ $poster->total }}</text>
				<text y="38" text-anchor="middle" class="ph" font-size="17" fill="{{ $p['accents'][0][1] }}">THINGS TO DO</text>
			</g>
		</g>
	</g>

	@foreach ($poster->featured as $n => $event)
		@php
			$y = $top + $n * $rowH;
			$tilt = $n % 2 === 0 ? -3 : 3;
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$delay = 1.0 + $n * 0.35;
			$lines = $event['lines'];
			$fs = [1 => 38, 2 => 34, 3 => 30][count($lines)];
			$lh = [1 => 42, 2 => 40, 3 => 34][count($lines)];
			$ty = $y + [1 => 62, 2 => 50, 3 => 36][count($lines)];
			$meta = implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']]));
		@endphp
		<g class="pm-drop" style="animation-delay: {{ $delay }}s">
			<g transform="translate(78 {{ $y + 8 }}) rotate({{ $tilt }} 72 72)" filter="url(#poster-shadow)">
				<rect x="-8" y="-8" width="160" height="160" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				@if ($event['photo'])
				<image href="{{ $event['photo'] }}" x="0" y="0" width="144" height="144" preserveAspectRatio="xMidYMid slice"/>
				@else
				<rect width="144" height="144" fill="{{ $fill }}"/>
				<text x="72" y="92" text-anchor="middle" class="ph" font-size="44" fill="{{ $onFill }}">{{ $event['month'] }}</text>
				@endif
			</g>
		</g>
		<g class="pm-pop" style="animation-delay: {{ $delay + 0.12 }}s">
			<g transform="translate(270 {{ $y + 4 }})">
				<g class="pm-bob" style="animation-delay: {{ $n * 0.3 }}s">
					<rect width="130" height="150" rx="16" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
					<text x="65" y="46" text-anchor="middle" class="ph" font-size="30" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
					<text x="65" y="126" text-anchor="middle" class="ph" font-size="78" fill="{{ $onFill }}" letter-spacing="-3">{{ $event['day'] }}</text>
				</g>
			</g>
		</g>
		<g class="pm-slide" style="animation-delay: {{ $delay + 0.2 }}s">
			@foreach ($lines as $k => $line)
			@php $squeeze = mb_strlen($line) * $fs * 0.8 > 608; @endphp
			<text x="432" y="{{ $ty + $k * $lh }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['ink'] }}" letter-spacing="-1" @if ($squeeze) textLength="608" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
			@endforeach
			@if ($meta !== '')
			<text x="434" y="{{ $ty + (count($lines) - 1) * $lh + 48 }}" class="pb" font-size="30" fill="{{ $p['ink'] }}" opacity=".75">{{ $meta }}</text>
			@endif
		</g>
	@endforeach

	<g class="pm-rise" style="animation-delay: {{ 1.0 + $count * 0.35 + 0.3 }}s">
		<g transform="rotate(1.5 540 {{ $footY + 60 }})">
			<rect x="60" y="{{ $footY }}" width="960" height="118" rx="18" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
			<g class="pm-pulse">
				<text x="100" y="{{ $footY + 74 }}" class="ph" font-size="44" fill="{{ $p['footerText'] }}">{{ $poster->more > 0 ? '+' . $poster->more . ' MORE' : 'SEE YOU THERE' }}</text>
			</g>
			<text x="980" y="{{ $footY + 74 }}" text-anchor="end" class="ph" font-size="40" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
		</g>
	</g>

	@php
		$spots = [[66, 250, 76, -12], [720, 36, 62, 8], [1030, $footY + 112, 64, 12]];
		for ($k = 1; $k < $count; $k++) {
			$spots[] = [36, $top + $k * $rowH - 4, 48, $k % 2 === 1 ? 10 : -8];
		}
		$spots[] = [40, $footY - 10, 60, -10];
	@endphp
	@include('posters.partials.decorations', ['spots' => $spots])
</svg>
