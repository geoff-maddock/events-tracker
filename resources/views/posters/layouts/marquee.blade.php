{{-- Marquee: a lit-up theatre sign with the title, a letterboard with a line per event, and the box office. --}}
@php
	$g = \App\Services\Posters\PosterLayouts::geometry('marquee', $poster);
	$parts = $g->parts();
	$count = $g->count;
	$rowH = $g->rowH;
	$pad = $g->pad;
	$boardH = $g->boardH;
	$boardY = $g->boardY;
	$footY = $g->footY;
@endphp
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1350" width="100%" role="img" aria-labelledby="poster-title" class="block h-auto w-full">
	<title id="poster-title">{{ $poster->title }}: {{ $poster->total }} coming up on Arcane City</title>
	@include('posters.partials.ground')
	@include('posters.partials.motion')

	<g class="{{ $parts['sign']['class'] }}" style="animation-delay: {{ ltrim((string) $parts['sign']['delay'], '0') }}s">
		<rect x="{{ $g::SIGN_X }}" y="{{ $g::SIGN_Y }}" width="{{ $g::SIGN_W }}" height="{{ $g::SIGN_H }}" rx="22" fill="{{ $p['panel'] }}" stroke="{{ $p['line'] }}" stroke-width="6" filter="url(#poster-shadow)"/>
		<rect x="114" y="92" width="852" height="188" rx="12" fill="none" stroke="{{ $p['highlight'] }}" stroke-width="3" opacity=".6"/>
		@foreach ($g->bulbs as $i => [$bx, $by])
		<g class="pm-blink" style="animation-delay: {{ $i % 4 < 2 ? '0' : '.5' }}s">
			<circle cx="{{ $bx }}" cy="{{ $by }}" r="11" fill="{{ $p['highlight'] }}" stroke="{{ $p['line'] }}" stroke-width="3"/>
		</g>
		@endforeach
		<text x="540" y="138" text-anchor="middle" class="ph" font-size="28" fill="{{ $p['highlight'] }}" letter-spacing="8">{{ $g->kicker }}</text>
		<text x="540" y="{{ $g->titleY }}" text-anchor="middle" class="ph" font-size="{{ $g->titleSize }}" fill="{{ $p['panelText'] }}" letter-spacing="-2">{{ $g->title }}</text>
		@if ($g->range !== '')
		<text x="540" y="266" text-anchor="middle" class="ph" font-size="26" fill="{{ $p['highlight'] }}" letter-spacing="4">{{ $g->range }}</text>
		@endif
	</g>

	<g class="{{ $parts['board']['class'] }}" style="animation-delay: {{ ltrim((string) $parts['board']['delay'], '0') }}s">
		<rect x="60" y="{{ $boardY }}" width="960" height="{{ $boardH }}" rx="16" fill="{{ $p['card'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		@for ($gy = $boardY + 22; $gy < $boardY + $boardH - 10; $gy += 30)
		<line x1="76" y1="{{ $gy }}" x2="1004" y2="{{ $gy }}" stroke="{{ $p['cardText'] }}" stroke-width="2" opacity=".07"/>
		@endfor
	</g>

	@foreach ($poster->featured as $n => $event)
		@php
			['y' => $y, 'fs' => $fs, 'ys' => $ys, 'meta' => $meta, 'metaY' => $metaY, 'textRight' => $textRight, 'squeeze' => $squeeze] = $g->rows[$n];
			[$fill, $onFill] = $p['accents'][$n % count($p['accents'])];
			$lines = $event['lines'];
		@endphp
		<g class="{{ $parts["card-$n"]['class'] }}" style="animation-delay: {{ $parts["card-$n"]['delay'] }}s">
			<g transform="translate(0 {{ $y }})">
				<g class="{{ $parts["date-$n"]['class'] }}" style="animation-delay: {{ $parts["date-$n"]['delay'] }}s">
					<rect x="90" y="6" width="124" height="118" rx="12" fill="{{ $fill }}" stroke="{{ $p['line'] }}" stroke-width="4"/>
					<text x="152" y="42" text-anchor="middle" class="ph" font-size="24" fill="{{ $onFill }}">{{ $event['dow'] }}</text>
					<text x="152" y="104" text-anchor="middle" class="ph" font-size="58" fill="{{ $onFill }}" letter-spacing="-2">{{ $event['day'] }}</text>
				</g>
				@foreach ($lines as $k => $line)
				<text x="244" y="{{ $ys[$k] }}" class="ph" font-size="{{ $fs }}" fill="{{ $p['cardText'] }}" letter-spacing="1" @if ($squeeze[$k]) textLength="{{ $textRight - 244 }}" lengthAdjust="spacingAndGlyphs" @endif>{{ $line }}</text>
				@endforeach
				@if ($meta !== '')
				<text x="246" y="{{ $metaY }}" class="pb" font-size="22" fill="{{ $p['cardText'] }}" opacity=".7">{{ $event['month'] }} {{ $event['day'] }}  ·  {{ $meta }}</text>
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

	<g class="{{ $parts['footer']['class'] }}" style="animation-delay: {{ $parts['footer']['delay'] }}s">
		<rect x="60" y="{{ $footY }}" width="960" height="100" rx="16" fill="{{ $p['footer'] }}" stroke="{{ $p['line'] }}" stroke-width="5" filter="url(#poster-shadow)"/>
		<g class="pm-pulse">
			<text x="100" y="{{ $footY + 64 }}" class="ph" font-size="36" fill="{{ $p['footerText'] }}">{{ $g->footText }}</text>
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
