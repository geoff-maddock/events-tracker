{{-- Ticket stubs: a box-office header with a date stamp, a ticket per event (date on the stub, flyer on the end) and a closing ticket. --}}
@php
	$count = count($poster->featured);
	$rowH = 178;
	$top = 290 + intdiv(890 - $count * $rowH, 2);
	$title = \Illuminate\Support\Str::limit(mb_strtoupper($poster->title), 18);
	$titleSize = mb_strlen($title) <= 13 ? 64 : 48;
	$footY = $top + $count * $rowH + 20;
	$stub = 'M14,0 H200 V150 H14 A14,14 0 0 1 0,136 V14 A14,14 0 0 1 14,0 Z';
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g class="pm-slam" style="animation-delay: .1s">
		<g transform="rotate(-1.5 540 150)">
			<rect x="60" y="56" width="960" height="190" rx="18" fill="{{ $p['panel'] }}" filter="url(#poster-shadow)"/>
			<text x="100" y="118" class="ph" font-size="32" fill="{{ $p['highlight'] }}" letter-spacing="6">{{ mb_strtoupper($poster->kicker) }}</text>
			<text x="96" y="{{ $titleSize > 50 ? 206 : 196 }}" class="ph" font-size="{{ $titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $title }}</text>
		</g>
	</g>

	@if ($poster->range !== '')
	<g class="pm-pop" style="animation-delay: .7s">
		<g transform="translate(860 150) rotate(-9)">
			<rect x="-130" y="-52" width="260" height="104" rx="10" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="6" stroke-dasharray="18 6"/>
			<text y="14" text-anchor="middle" class="ph" font-size="{{ mb_strlen($poster->range) <= 9 ? 40 : 28 }}" fill="{{ $p['highlight'] }}">{{ mb_strtoupper($poster->range) }}</text>
		</g>
	</g>
	@endif

	@foreach ($poster->featured as $n => $event)
		@php
			$y = $top + $n * $rowH;
			$tilt = $n % 2 === 0 ? -1.2 : 1.2;
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
			$fs = [1 => 34, 2 => 30, 3 => 24][count($lines)];
			$ys = [1 => [92], 2 => [76, 108], 3 => [62, 88, 114]][count($lines)];
			$meta = implode('  ·  ', array_filter([$event['venue'], $event['time'], $event['age']]));
			$textRight = $event['photo'] ? 800 : 930;
		@endphp
		<g class="{{ $n % 2 === 0 ? 'pm-slide-left' : 'pm-slide' }}" style="animation-delay: {{ 1.0 + $n * 0.3 }}s">
			<g transform="translate(60 {{ $y }}) rotate({{ $tilt }} 480 75)">
				<g filter="url(#poster-shadow)">
					<rect width="960" height="150" rx="14" fill="{{ $p['card'] }}"/>
				</g>
				<path d="{{ $stub }}" fill="{{ $fill }}"/>
				<rect width="960" height="150" rx="14" fill="none" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<line x1="200" y1="20" x2="200" y2="130" stroke="{{ $p['line'] }}" stroke-width="3" stroke-dasharray="6 8"/>
				<circle cx="200" cy="0" r="14" fill="{{ $p['bg'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<circle cx="200" cy="150" r="14" fill="{{ $p['bg'] }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
				<text x="100" y="44" text-anchor="middle" class="ph" font-size="26" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
				<text x="100" y="110" text-anchor="middle" class="ph" font-size="66" fill="{{ $onFill }}" letter-spacing="-2">{{ $event['day'] }}</text>
				<text x="100" y="136" text-anchor="middle" class="ph" font-size="20" fill="{{ $onFill }}" letter-spacing="3">{{ $event['month'] }}</text>
				<text x="232" y="34" class="pb" font-size="16" fill="{{ $p['cardText'] }}" opacity=".55" letter-spacing="4">ADMIT ONE · No. {{ str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT) }}</text>
				@foreach ($lines as $k => $line)
				@php $squeeze = mb_strlen($line) * $fs * 0.8 > $textRight - 232; @endphp
				<text x="232" y="{{ $ys[$k] }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['cardText'] }}" letter-spacing="-1" @if ($squeeze) textLength="{{ $textRight - 232 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
				@endforeach
				@if ($meta !== '')
				<text x="232" y="138" class="pb" font-size="20" fill="{{ $p['cardText'] }}" opacity=".75">{{ $meta }}</text>
				@endif
				@if ($event['photo'])
				<rect x="818" y="13" width="124" height="124" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
				<image href="{{ $event['photo'] }}" x="822" y="17" width="116" height="116" preserveAspectRatio="xMidYMid slice"/>
				@endif
			</g>
		</g>
	@endforeach

	<g class="pm-rise" style="animation-delay: {{ 1.0 + $count * 0.3 + 0.3 }}s">
		<g transform="rotate(1 540 {{ $footY + 55 }})">
			<g filter="url(#poster-shadow)">
				<rect x="60" y="{{ $footY }}" width="960" height="110" rx="14" fill="{{ $p['footer'] }}"/>
			</g>
			<rect x="60" y="{{ $footY }}" width="960" height="110" rx="14" fill="none" stroke="{{ $p['line'] }}" stroke-width="4"/>
			<line x1="260" y1="{{ $footY + 18 }}" x2="260" y2="{{ $footY + 92 }}" stroke="{{ $p['footerText'] }}" stroke-width="3" stroke-dasharray="6 8"/>
			<g class="pm-pulse">
				<text x="160" y="{{ $footY + 70 }}" text-anchor="middle" class="ph" font-size="40" fill="{{ $p['footerText'] }}">{{ $poster->more > 0 ? '+' . $poster->more : '♥' }}</text>
			</g>
			<text x="296" y="{{ $footY + 68 }}" class="ph" font-size="36" fill="{{ $p['footerText'] }}">{{ $poster->more > 0 ? 'MORE AT' : 'SEE YOU AT' }}</text>
			<text x="980" y="{{ $footY + 68 }}" text-anchor="end" class="ph" font-size="36" fill="{{ $p['footerHighlight'] }}">ARCANE.CITY</text>
		</g>
	</g>

	@php
		$spots = [[66, 60, 78, -14], [1034, $footY + 108, 64, 12], [80, 258, 60, 10]];
		for ($k = 1; $k < $count; $k++) {
			$spots[] = [$k % 2 === 1 ? 1040 : 40, $top + $k * $rowH - 14, 56, $k % 2 === 1 ? 10 : -10];
		}
		$spots[] = [44, $footY + 4, 60, -8];
	@endphp
	@include('posters.partials.decorations', ['spots' => $spots])
</svg>
