{{-- Marquee: a lit-up theatre sign with the title, a letterboard with a line per event, and the box office. --}}
@php
	$count = count($poster->featured);
	// rows stretch to fill the board when there are few of them
	$rowH = $count >= 5 ? 150 : min(190, intdiv(760, max(1, $count)));
	$pad = intdiv($rowH - 150, 2);
	$boardH = $count * $rowH + 50;
	$boardY = 372 + intdiv(810 - $boardH, 2);
	$title = \Illuminate\Support\Str::limit(mb_strtoupper($poster->title), 20);
	$titleSize = mb_strlen($title) <= 12 ? 84 : (mb_strlen($title) <= 16 ? 66 : 54);
	$bulbs = [];
	for ($x = 84; $x <= 996; $x += 48) {
		$bulbs[] = [$x, 62];
		$bulbs[] = [$x, 308];
	}
	for ($y = 112; $y <= 262; $y += 50) {
		$bulbs[] = [82, $y];
		$bulbs[] = [998, $y];
	}
	$footY = 1210;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g class="pm-slam" style="animation-delay: .1s">
		<rect x="60" y="40" width="960" height="290" rx="22" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="6" filter="url(#poster-shadow)"/>
		<rect x="114" y="92" width="852" height="188" rx="12" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="3" opacity=".6"/>
		@foreach ($bulbs as $i => [$bx, $by])
		<g class="pm-blink" style="animation-delay: {{ $i % 4 < 2 ? '0' : '.5' }}s">
			<circle cx="{{ $bx }}" cy="{{ $by }}" r="11" fill="{{ $p['highlight'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
		</g>
		@endforeach
		<text x="540" y="138" text-anchor="middle" class="ph" font-size="28" fill="{{ $p['highlight'] }}" letter-spacing="8">{{ mb_strtoupper($poster->kicker) }}</text>
		<text x="540" y="{{ $poster->range !== '' ? 226 : 240 }}" text-anchor="middle" class="ph" font-size="{{ $titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $title }}</text>
		@if ($poster->range !== '')
		<text x="540" y="266" text-anchor="middle" class="ph" font-size="26" fill="{{ $p['highlight'] }}" letter-spacing="4">{{ mb_strtoupper($poster->range) }}</text>
		@endif
	</g>

	<g class="pm-rise" style="animation-delay: .5s">
		<rect x="60" y="{{ $boardY }}" width="960" height="{{ $boardH }}" rx="16" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		@for ($gy = $boardY + 22; $gy < $boardY + $boardH - 10; $gy += 30)
		<line x1="76" y1="{{ $gy }}" x2="1004" y2="{{ $gy }}" stroke="{{ $p['cardText'] }}" stroke-width="2" opacity=".07"/>
		@endfor
	</g>

	@foreach ($poster->featured as $n => $event)
		@php
			$y0 = $boardY + 25 + $n * $rowH;
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
			$fs = [1 => 40, 2 => 32, 3 => 26][count($lines)];
			$ys = [1 => [76], 2 => [58, 94], 3 => [44, 74, 104]][count($lines)];
			$meta = implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']]));
			$textRight = $event['photo'] ? 852 : 990;
			$delay = 1.0 + $n * 0.3;
		@endphp
		<g class="pm-slide" style="animation-delay: {{ $delay }}s">
			<g transform="translate(0 {{ $y0 + $pad }})">
				<g class="pm-pop" style="animation-delay: {{ $delay + 0.15 }}s">
					<rect x="90" y="6" width="124" height="118" rx="12" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
					<text x="152" y="42" text-anchor="middle" class="ph" font-size="24" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
					<text x="152" y="104" text-anchor="middle" class="ph" font-size="58" fill="{{ $onFill }}" letter-spacing="-2">{{ $event['day'] }}</text>
				</g>
				@foreach ($lines as $k => $line)
				@php $squeeze = mb_strlen($line) * $fs * 0.8 > $textRight - 244; @endphp
				<text x="244" y="{{ $ys[$k] }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['cardText'] }}" letter-spacing="1" @if ($squeeze) textLength="{{ $textRight - 244 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
				@endforeach
				@if ($meta !== '')
				<text x="246" y="{{ count($lines) === 3 ? 130 : 126 }}" class="pb" font-size="22" fill="{{ $p['cardText'] }}" opacity=".7">{{ $event['month'] }} {{ $event['day'] }}  ·  {{ $meta }}</text>
				@endif
				@if ($event['photo'])
				<rect x="868" y="4" width="124" height="124" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
				<image href="{{ $event['photo'] }}" x="872" y="8" width="116" height="116" preserveAspectRatio="xMidYMid slice"/>
				@endif
				@if ($n < $count - 1)
				<line x1="90" y1="{{ $rowH - 6 - $pad }}" x2="990" y2="{{ $rowH - 6 - $pad }}" stroke="{{ $p['cardText'] }}" stroke-width="3" stroke-dasharray="4 10" opacity=".25"/>
				@endif
			</g>
		</g>
	@endforeach

	<g class="pm-rise" style="animation-delay: {{ 1.0 + $count * 0.3 + 0.3 }}s">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="16" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<g class="pm-pulse">
			<text x="100" y="{{ $footY + 64 }}" class="ph" font-size="36" fill="{{ $p['footerText'] }}">{{ $poster->more > 0 ? '+' . $poster->more . ' MORE SHOWING' : 'NOW SHOWING' }}</text>
		</g>
		<text x="980" y="{{ $footY + 64 }}" text-anchor="end" class="ph" font-size="36" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
	</g>

	@include('posters.partials.decorations', ['spots' => [
		[1010, 44, 78, 12],
		[68, 336, 74, -12],
		[1036, $boardY + $boardH - 16, 70, 10],
		[44, $boardY + intdiv($boardH, 3), 60, -8],
		[1030, $footY + 100, 62, 14],
		[540, 26, 56, -6],
		[1042, $boardY + intdiv($boardH, 3), 56, 8],
		[52, $footY - 4, 58, -10],
		[44, $boardY + intdiv($boardH * 2, 3), 56, 6],
	]])
</svg>
